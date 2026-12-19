<?php

use App\Identity\Domain\Enum\StaffRole;
use App\Notification\Domain\Enum\EventType;
use App\WorkOrder\Application\TransitionWorkOrder;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use App\WorkOrder\Domain\Workflow\WorkOrderWorkflow;
use App\WorkOrder\Infrastructure\Persistence\WorkOrderRepository;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/StaffFixture.php';
#[RunTestsInSeparateProcesses]
final class WorkOrderTest extends TestCase
{
    use StaffFixture;

    private function api(string $method, string $path, int $status, array $body = [], string $token = ''): array
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $kernel = $app->make(Kernel::class);
        $token = $token ?: $this->session();
        $request = Request::create('/api/'.$path, $method, [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertSame($status, $response->getStatusCode(), $method.' '.$path.' '.$response->getContent());

        return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_invalid_work_orders(): void
    {
        $this->api(Request::METHOD_GET, 'work-orders/0', 422);
        $this->api(Request::METHOD_GET, 'work-orders/'.PHP_INT_MAX, 404);
        $this->api(Request::METHOD_POST, 'work-orders/'.PHP_INT_MAX.'/transitions', 404, ['status' => WorkOrderStatus::Inspecting->value]);
        $this->api(Request::METHOD_GET, 'work-orders?status=unknown', 422);
        $this->api(Request::METHOD_POST, 'work-orders', 422);
        $this->api(Request::METHOD_POST, 'work-orders', 422, ['vehicle_id' => PHP_INT_MAX]);
        $this->api(Request::METHOD_POST, 'work-orders', 422, ['vehicle_id' => PHP_INT_MAX, 'booking_id' => PHP_INT_MAX]);
    }

    public function test_work_order_workflow(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(8));
        $actor = random_int(10000000, 99999999);
        $customer = $this->api(Request::METHOD_POST, 'customers', 201, ['name' => 'Alice', 'phone' => '12345', 'email' => $token.'@example.org'])['id'];
        try {
            $vehicle = $this->api(Request::METHOD_POST, "customers/$customer/vehicles", 201, ['plate_number' => substr($token, 0, 10), 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            $mechanic = $db->query("INSERT INTO mechanics(name) VALUES ('$token') RETURNING id")->fetchColumn();
            $order = $this->api(Request::METHOD_POST, 'work-orders', 201, ['vehicle_id' => $vehicle, 'actor_id' => $actor]);
            $id = $order['id'];
            $path = "work-orders/$id";
            self::assertSame($order, $this->api(Request::METHOD_GET, "work-orders?vehicle_id=$vehicle&status=".WorkOrderStatus::Draft->value, 200)['data'][0]);
            $change = function (WorkOrderStatus $status, int $code = 200, array $fields = [], string $auth = '') use (&$order, $path, $actor) {
                $body = $fields + ['actor_id' => $actor, 'status' => $status->value, 'version' => $order['version']];
                $result = $this->api(Request::METHOD_POST, "$path/transitions", $code, $body, $auth);
                if ($code === 200) {
                    self::assertSame($status->value, $result['status']);
                    $order = $result;
                }
            };
            $change(WorkOrderStatus::Inspecting, 422);
            $change(WorkOrderStatus::Inspecting, 200, ['findings' => 'Worn belt']);
            $change(WorkOrderStatus::Cancelled, 409, ['version' => 1, 'reason' => 'late']);
            $change(WorkOrderStatus::WaitingForApproval, 422);
            $line = ['name' => 'belt', 'amount_cents' => 5000];
            $change(WorkOrderStatus::WaitingForApproval, 422, ['estimate' => [$line, $line]]);
            $change(WorkOrderStatus::WaitingForApproval, 422, ['estimate' => [['kind' => 'unknown'] + $line]]);
            $change(WorkOrderStatus::WaitingForApproval, 200, ['estimate' => [['name' => 'belt', 'amount_cents' => 5000]]]);
            $change(WorkOrderStatus::Approved, 403, ['actor_id' => $actor], $this->session(StaffRole::Receptionist));
            $change(WorkOrderStatus::Approved, 200, [], $this->session(StaffRole::Manager));
            $change(WorkOrderStatus::InProgress, 409);
            $assignment = ['actor_id' => $actor, 'mechanic_id' => $mechanic, 'version' => $order['version']];
            $db->exec("UPDATE mechanics SET active=false WHERE id=$mechanic");
            $this->api(Request::METHOD_POST, "$path/assignments", 409, $assignment);
            $db->exec("UPDATE mechanics SET active=true WHERE id=$mechanic");
            $order = $this->api(Request::METHOD_POST, "$path/assignments", 200, $assignment);
            $this->api(Request::METHOD_POST, "$path/assignments", 409, ['version' => $order['version']] + $assignment);
            $tech = $this->session(StaffRole::Mechanic, $mechanic);
            $this->api(Request::METHOD_GET, $path, 200, [], $tech);
            $this->api(Request::METHOD_POST, "$path/assignments", 403, $assignment, $tech);
            $this->api(Request::METHOD_POST, 'bookings', 403, [], $tech);
            self::assertSame([$id], array_column($this->api(Request::METHOD_GET, 'work-orders?mechanic_id=999', 200, [], $tech)['data'], 'id'));
            $other = $db->query("INSERT INTO work_orders(vehicle_id,created_by) VALUES ($vehicle,$actor) RETURNING id")->fetchColumn();
            try {
                self::assertSame([$id], array_column($this->api(Request::METHOD_GET, "work-orders?vehicle_id=$vehicle", 200, [], $tech)['data'], 'id'));
                $this->api(Request::METHOD_GET, "work-orders/$other", 403, [], $tech);
                $this->api(Request::METHOD_GET, "work-orders/$other/history", 403, [], $tech);
                $this->api(Request::METHOD_POST, "work-orders/$other/transitions", 403, ['status' => WorkOrderStatus::InProgress->value], $tech);
            } finally {
                $db->exec("DELETE FROM work_orders WHERE id=$other");
            }
            $change(WorkOrderStatus::InProgress, 403, [], $this->session(StaffRole::Receptionist));
            $db->exec("UPDATE mechanics SET active=false WHERE id=$mechanic");
            $change(WorkOrderStatus::InProgress, 409);
            $db->exec("UPDATE mechanics SET active=true WHERE id=$mechanic");
            $change(WorkOrderStatus::InProgress, 200, [], $tech);
            $change(WorkOrderStatus::OnHold, 422);
            $change(WorkOrderStatus::OnHold, 200, ['reason' => 'Parts']);
            $db->exec("UPDATE mechanics SET active=false WHERE id=$mechanic");
            $change(WorkOrderStatus::InProgress, 409);
            $db->exec("UPDATE mechanics SET active=true WHERE id=$mechanic");
            $change(WorkOrderStatus::InProgress);
            self::assertSame([6], $db->query("SELECT (payload->>'version')::int FROM outbox_messages WHERE payload->>'work_order_id'='$id' AND event_type='".EventType::WorkOrderStarted->value."'")->fetchAll(PDO::FETCH_COLUMN));
            $change(WorkOrderStatus::WaitingForPayment, 409, ['completed_items' => []]);
            $change(WorkOrderStatus::WaitingForPayment, 409, ['completed_items' => ['other']]);
            $change(WorkOrderStatus::WaitingForPayment, 200, ['completed_items' => ['belt']]);
            $change(WorkOrderStatus::Completed, 409, ['paid' => true]);
            $invoice = $this->api(Request::METHOD_POST, "$path/invoice", 201, ['actor_id' => $actor]);
            self::assertSame(5000, $invoice['labor_cents']);
            $db->exec("INSERT INTO work_order_paid_invoices(work_order_id, invoice_ref) VALUES ($id, '$token')");
            $this->api(Request::METHOD_POST, 'invoices/'.$invoice['id'].'/void', 409, ['actor_id' => $actor, 'reason' => 'Already paid']);
            $change(WorkOrderStatus::Completed);
            $change(WorkOrderStatus::Cancelled, 409, ['reason' => 'late']);
            self::assertSame($order, $this->api(Request::METHOD_GET, $path, 200));
            $history = $this->api(Request::METHOD_GET, "$path/history", 200);
            self::assertSame([1, 2, 3, 4, 6, 7, 8, 9, 10], array_column($history, 'version'));
            self::assertSame([$this->sessions[StaffRole::Admin->value][1], $this->sessions[StaffRole::Manager->value][1], $this->sessions[StaffRole::Mechanic->value.$mechanic][1]], array_values(array_unique(array_column($history, 'actor_id'))));
            self::assertSame(EventType::PaymentRecorded->value, $db->query("SELECT event_type FROM outbox_messages WHERE payload->>'work_order_id'='$id' AND payload->>'invoice_ref'='$token'")->fetchColumn());
            self::assertSame(6, $db->query("SELECT count(*) FROM outbox_messages WHERE payload->>'work_order_id'='$id'")->fetchColumn());
        } finally {
            $ids = "SELECT id FROM work_orders WHERE vehicle_id IN (SELECT id FROM vehicles WHERE customer_id=$customer)";
            $db->exec("DELETE FROM outbox_messages WHERE payload->>'work_order_id' IN (SELECT id::text FROM ($ids) AS orders);
                DELETE FROM invoices WHERE work_order_id IN ($ids);
                DELETE FROM work_order_paid_invoices WHERE work_order_id IN ($ids);
                DELETE FROM work_order_history WHERE work_order_id IN ($ids);
                DELETE FROM work_orders WHERE id IN ($ids);
                DELETE FROM staff_users WHERE mechanic_id IN (SELECT id FROM mechanics WHERE name='$token');
                DELETE FROM mechanics WHERE name='$token';
                DELETE FROM vehicles WHERE customer_id=$customer;
                DELETE FROM customers WHERE id=$customer");
        }
    }

    public function test_booking_concurrency_and_atomic_outbox(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $key = bin2hex(random_bytes(6));
        $customer = $this->api(Request::METHOD_POST, 'customers', 201, ['name' => 'Test', 'phone' => '12345', 'email' => $key.'@example.org'])['id'];
        try {
            $vehicles = [];
            foreach (['A', 'B'] as $prefix) {
                $vehicles[] = $this->api(Request::METHOD_POST, "customers/$customer/vehicles", 201, ['plate_number' => $prefix.substr($key, 0, 8), 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            }
            $service = $db->query("INSERT INTO services(code,name) VALUES ('$key','Check') RETURNING id")->fetchColumn();
            $booking = $db->query("INSERT INTO bookings(customer_id,vehicle_id,service_id,starts_at,ends_at,status) VALUES ($customer,$vehicles[0],$service,now(),now()+interval '1 hour','active') RETURNING id")->fetchColumn();
            $this->api(Request::METHOD_POST, 'work-orders', 422, ['vehicle_id' => $vehicles[1], 'booking_id' => $booking]);
            $body = ['vehicle_id' => $vehicles[0], 'booking_id' => $booking];
            $order = $this->api(Request::METHOD_POST, 'work-orders', 201, $body);
            $id = $order['id'];
            self::assertSame([WorkOrderStatus::Draft->value, 1, $booking], [$order['status'], $order['version'], $order['booking_id']]);
            $db->exec("UPDATE bookings SET status='cancelled' WHERE id=$booking");
            $this->api(Request::METHOD_POST, 'work-orders', 422, $body);
            $this->raceInspections($db, $id);
            $path = "work-orders/$id";
            $before = $this->api(Request::METHOD_GET, $path, 200);
            self::assertSame(2, $before['version']);
            self::assertSame(WorkOrderStatus::Inspecting->value, $before['status']);

            // Shadow the outbox only in this session. Its insert must fail after history is written.
            $db->exec('CREATE TEMP TABLE outbox_messages(event_type text CHECK (false), payload jsonb)');
            $transition = new TransitionWorkOrder(new WorkOrderRepository($db));
            $input = (object) ['status' => WorkOrderStatus::WaitingForApproval->value, 'estimate' => [(object) ['name' => 'belt', 'amount_cents' => 500]]];
            try {
                $transition->execute($id, 2, $input, ['role' => StaffRole::Admin->value, 'id' => $order['created_by']], null);
                self::fail('Expected outbox failure.');
            } catch (PDOException $e) {
                self::assertSame('23514', $e->getCode());
            } finally {
                $db->exec('DROP TABLE pg_temp.outbox_messages');
            }
            self::assertSame($before, $this->api(Request::METHOD_GET, $path, 200));
            self::assertSame([1, 2], array_column($this->api(Request::METHOD_GET, "$path/history", 200), 'version'));
            self::assertSame(1, $db->query("SELECT count(*) FROM outbox_messages WHERE payload->>'work_order_id'='$id'")->fetchColumn());
        } finally {
            $ids = "SELECT id FROM work_orders WHERE vehicle_id IN (SELECT id FROM vehicles WHERE customer_id=$customer)";
            $db->exec("DELETE FROM public.outbox_messages WHERE payload->>'work_order_id' IN (SELECT id::text FROM ($ids) AS orders);
                DELETE FROM work_order_history WHERE work_order_id IN ($ids);
                DELETE FROM work_orders WHERE id IN ($ids);
                DELETE FROM bookings WHERE customer_id=$customer;
                DELETE FROM services WHERE code='$key';
                DELETE FROM vehicles WHERE customer_id=$customer;
                DELETE FROM customers WHERE id=$customer");
        }
    }

    private function raceInspections(PDO $db, int $id): void
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $request = Illuminate\Http\Request::create('/api/work-orders/'.$argv[1].'/transitions', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.trim(stream_get_contents(STDIN)), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $argv[2]);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            exit(match ($response->getStatusCode()) { 200 => 0, 409 => 2, default => 1 });
            PHP;
        $workers = [];
        $db->beginTransaction();
        try {
            $db->query("SELECT id FROM work_orders WHERE id=$id FOR UPDATE");
            foreach (['belt', 'wheel'] as $finding) {
                $body = ['version' => 1, 'status' => WorkOrderStatus::Inspecting->value, 'findings' => $finding];
                $workers[] = proc_open([PHP_BINARY, '-r', $script, (string) $id, json_encode($body)], [0 => ['pipe', 'r']], $pipes, dirname(__DIR__));
                fwrite($pipes[0], $this->session());
                fclose($pipes[0]);
            }
            for ($i = 0; $i < 400; $i++) {
                $db->exec('SELECT pg_stat_clear_snapshot()');
                $waiting = $db->query("SELECT count(*) FROM pg_stat_activity WHERE datname=current_database() AND wait_event_type='Lock' AND query LIKE 'SELECT * FROM work_orders WHERE id = % FOR UPDATE%'")->fetchColumn();
                if ($waiting >= 2) {
                    break;
                }
                usleep(25000);
            }
        } finally {
            $db->rollBack();
            $statuses = array_map('proc_close', $workers);
        }
        self::assertGreaterThanOrEqual(2, $waiting);
        sort($statuses);
        self::assertSame([0, 2], $statuses);
    }

    public function test_missing_transition_guards(): void
    {
        foreach ([
            [WorkOrderStatus::Draft, WorkOrderStatus::Inspecting],
            [WorkOrderStatus::Inspecting, WorkOrderStatus::WaitingForApproval],
            [WorkOrderStatus::WaitingForApproval, WorkOrderStatus::Approved],
            [WorkOrderStatus::WaitingForApproval, WorkOrderStatus::Rejected],
            [WorkOrderStatus::InProgress, WorkOrderStatus::OnHold],
            [WorkOrderStatus::InProgress, WorkOrderStatus::WaitingForPayment],
            [WorkOrderStatus::Draft, WorkOrderStatus::Cancelled],
            [WorkOrderStatus::Inspecting, WorkOrderStatus::Cancelled],
            [WorkOrderStatus::WaitingForApproval, WorkOrderStatus::Cancelled],
            [WorkOrderStatus::Approved, WorkOrderStatus::Cancelled],
        ] as [$from, $target]) {
            $order = ['status' => $from->value, 'estimate' => [], 'findings' => null];
            try {
                WorkOrderWorkflow::advance($order, (object) ['status' => $target->value]);
                self::fail("Missing guard for {$from->value} -> {$target->value}");
            } catch (InvalidArgumentException|DomainException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_transition_matrix(): void
    {
        $allowed = [
            WorkOrderStatus::Draft->value => [WorkOrderStatus::Inspecting, WorkOrderStatus::Cancelled],
            WorkOrderStatus::Inspecting->value => [WorkOrderStatus::WaitingForApproval, WorkOrderStatus::Cancelled],
            WorkOrderStatus::WaitingForApproval->value => [WorkOrderStatus::Approved, WorkOrderStatus::Rejected, WorkOrderStatus::Cancelled],
            WorkOrderStatus::Approved->value => [WorkOrderStatus::InProgress, WorkOrderStatus::Cancelled],
            WorkOrderStatus::InProgress->value => [WorkOrderStatus::OnHold, WorkOrderStatus::WaitingForPayment],
            WorkOrderStatus::OnHold->value => [WorkOrderStatus::InProgress],
            WorkOrderStatus::WaitingForPayment->value => [WorkOrderStatus::Completed],
            WorkOrderStatus::Rejected->value => [], WorkOrderStatus::Cancelled->value => [], WorkOrderStatus::Completed->value => [],
        ];
        foreach (WorkOrderStatus::cases() as $from) {
            $targets = $allowed[$from->value];
            foreach (WorkOrderStatus::cases() as $to) {
                $estimate = [(object) ['name' => 'belt', 'amount_cents' => 100]];
                $input = (object) ['status' => $to->value, 'reason' => 'reason', 'estimate' => $estimate, 'findings' => 'wear', 'completed_items' => ['belt']];
                try {
                    $result = WorkOrderWorkflow::advance(['status' => $from->value, 'estimate' => $estimate, 'findings' => 'wear'], $input);
                    self::assertContains($to, $targets, "{$from->value} -> {$to->value}");
                    self::assertSame($to->value, $result['status']);
                } catch (DomainException) {
                    self::assertNotContains($to, $targets, "{$from->value} -> {$to->value}");
                }
            }
        }
    }
}
