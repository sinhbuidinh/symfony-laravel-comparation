<?php

use App\EventType;
use App\WorkOrderWorkflow;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class WorkOrderTest extends TestCase
{
    private function api(string $method, string $path, int $status, array $body = [], string $token = ''): array
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $kernel = $app->make(Kernel::class);
        $request = Request::create('/api/'.$path, $method, [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertSame($status, $response->getStatusCode(), $method.' '.$path.' '.$response->getContent());

        return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_work_order_workflow(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(8));
        $actor = random_int(10000000, 99999999);
        $customer = $this->api('POST', 'customers', 201, ['name' => 'Alice', 'phone' => '12345', 'email' => $token.'@example.org'])['id'];
        try {
            $vehicle = $this->api('POST', "customers/$customer/vehicles", 201, ['plate_number' => substr($token, 0, 10), 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            $mechanic = $db->query("INSERT INTO mechanics(name) VALUES ('$token') RETURNING id")->fetchColumn();
            $db->prepare('INSERT INTO work_order_approvers VALUES (?, ?)')->execute([$actor, hash('sha256', $token)]);
            $order = $this->api('POST', 'work-orders', 201, ['vehicle_id' => $vehicle, 'actor_id' => $actor]);
            $id = $order['id'];
            $path = "work-orders/$id";
            self::assertSame($order, $this->api('GET', "work-orders?vehicle_id=$vehicle&status=DRAFT", 200)['data'][0]);
            $change = function (string $status, int $code = 200, array $fields = [], string $auth = '') use (&$order, $path, $actor) {
                $body = $fields + ['actor_id' => $actor, 'status' => $status, 'version' => $order['version']];
                $result = $this->api('POST', "$path/transitions", $code, $body, $auth);
                if ($code === 200) {
                    self::assertSame($status, $result['status']);
                    $order = $result;
                }
            };
            $change('INSPECTING', 422);
            $change('INSPECTING', 200, ['findings' => 'Worn belt']);
            $change('CANCELLED', 409, ['version' => 1, 'reason' => 'late']);
            $change('WAITING_FOR_APPROVAL', 422);
            $change('WAITING_FOR_APPROVAL', 200, ['estimate' => [['name' => 'belt', 'amount_cents' => 5000]]]);
            $change('APPROVED', 403);
            $change('APPROVED', 403, ['actor_id' => $actor + 1], $token);
            $change('APPROVED', 200, [], $token);
            $change('IN_PROGRESS', 409);
            $assignment = ['actor_id' => $actor, 'mechanic_id' => $mechanic, 'version' => $order['version']];
            $db->exec("UPDATE mechanics SET active=false WHERE id=$mechanic");
            $this->api('POST', "$path/assignments", 409, $assignment);
            $db->exec("UPDATE mechanics SET active=true WHERE id=$mechanic");
            $order = $this->api('POST', "$path/assignments", 200, $assignment);
            $change('IN_PROGRESS');
            $change('ON_HOLD', 422);
            $change('ON_HOLD', 200, ['reason' => 'Parts']);
            $change('IN_PROGRESS');
            $change('WAITING_FOR_PAYMENT', 409, ['completed_items' => []]);
            $change('WAITING_FOR_PAYMENT', 200, ['completed_items' => ['belt']]);
            $change('COMPLETED', 409, ['paid' => true]);
            $invoice = $this->api('POST', "$path/invoice", 201, ['actor_id' => $actor]);
            self::assertSame(5000, $invoice['labor_cents']);
            $db->exec("INSERT INTO work_order_paid_invoices(work_order_id, invoice_ref) VALUES ($id, '$token')");
            $this->api('POST', 'invoices/'.$invoice['id'].'/void', 409, ['actor_id' => $actor, 'reason' => 'Already paid']);
            $change('COMPLETED');
            $change('CANCELLED', 409, ['reason' => 'late']);
            self::assertSame($order, $this->api('GET', $path, 200));
            $history = $this->api('GET', "$path/history", 200);
            self::assertSame([1, 2, 3, 4, 6, 7, 8, 9, 10], array_column($history, 'version'));
            self::assertSame([$actor], array_unique(array_column($history, 'actor_id')));
            self::assertSame(EventType::PaymentRecorded->value, $db->query("SELECT event_type FROM outbox_messages WHERE payload->>'work_order_id'='$id' AND payload->>'invoice_ref'='$token'")->fetchColumn());
            self::assertSame(6, $db->query("SELECT count(*) FROM outbox_messages WHERE payload->>'work_order_id'='$id'")->fetchColumn());
        } finally {
            $ids = "SELECT id FROM work_orders WHERE vehicle_id IN (SELECT id FROM vehicles WHERE customer_id=$customer)";
            $db->exec("DELETE FROM outbox_messages WHERE payload->>'work_order_id' IN (SELECT id::text FROM ($ids) AS orders);
                DELETE FROM invoices WHERE work_order_id IN ($ids);
                DELETE FROM work_order_paid_invoices WHERE work_order_id IN ($ids);
                DELETE FROM work_order_history WHERE work_order_id IN ($ids);
                DELETE FROM work_orders WHERE id IN ($ids);
                DELETE FROM work_order_approvers WHERE actor_id=$actor AND token_hash='".hash('sha256', $token)."';
                DELETE FROM mechanics WHERE name='$token';
                DELETE FROM vehicles WHERE customer_id=$customer;
                DELETE FROM customers WHERE id=$customer");
        }
    }

    public function test_transition_matrix(): void
    {
        $allowed = [
            'DRAFT' => ['INSPECTING', 'CANCELLED'],
            'INSPECTING' => ['WAITING_FOR_APPROVAL', 'CANCELLED'],
            'WAITING_FOR_APPROVAL' => ['APPROVED', 'REJECTED', 'CANCELLED'],
            'APPROVED' => ['IN_PROGRESS', 'CANCELLED'],
            'IN_PROGRESS' => ['ON_HOLD', 'WAITING_FOR_PAYMENT'],
            'ON_HOLD' => ['IN_PROGRESS'],
            'WAITING_FOR_PAYMENT' => ['COMPLETED'],
            'REJECTED' => [], 'CANCELLED' => [], 'COMPLETED' => [],
        ];
        foreach ($allowed as $from => $targets) {
            foreach (array_keys($allowed) as $to) {
                $estimate = [(object) ['name' => 'belt', 'amount_cents' => 100]];
                $input = (object) ['status' => $to, 'reason' => 'reason', 'estimate' => $estimate, 'findings' => 'wear', 'completed_items' => ['belt']];
                try {
                    $result = WorkOrderWorkflow::advance(['status' => $from, 'estimate' => $estimate, 'findings' => 'wear'], $input);
                    self::assertContains($to, $targets, "$from -> $to");
                    self::assertSame($to, $result['status']);
                } catch (DomainException) {
                    self::assertNotContains($to, $targets, "$from -> $to");
                }
            }
        }
    }
}
