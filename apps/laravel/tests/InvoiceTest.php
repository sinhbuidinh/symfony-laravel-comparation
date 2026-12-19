<?php

use App\Identity\Domain\Enum\StaffRole;
use App\Invoice\Application\GenerateInvoice;
use App\Invoice\Infrastructure\Persistence\InvoiceRepository;
use App\Pricing\Application\CalculatePrice;
use App\Pricing\Domain\Enum\LineKind;
use App\Pricing\Domain\Enum\PromotionCode;
use App\Shared\Infrastructure\SqlState;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/StaffFixture.php';
#[RunTestsInSeparateProcesses]
final class InvoiceTest extends TestCase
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

    private function withOrder(callable $exercise): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(8));
        $actor = random_int(10000000, 99999999);
        $customer = $this->api(Request::METHOD_POST, 'customers', 201, ['name' => 'Alice', 'phone' => '12345', 'email' => $token.'@example.org'])['id'];
        try {
            $vehicle = $this->api(Request::METHOD_POST, "customers/$customer/vehicles", 201, ['plate_number' => substr($token, 0, 10), 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            $db->exec("UPDATE customers SET is_member = true WHERE id = $customer");
            $status = WorkOrderStatus::WaitingForPayment->value;
            $id = $db->query("INSERT INTO work_orders(vehicle_id, created_by, status, insured) VALUES ($vehicle, $actor, '$status', true) RETURNING id")->fetchColumn();
            $exercise($db, $id, $actor);
        } finally {
            if (isset($id)) {
                $db->exec("DELETE FROM invoices WHERE work_order_id=$id; DELETE FROM work_orders WHERE id=$id");
            }
            $db->exec("DELETE FROM vehicles WHERE customer_id=$customer; DELETE FROM customers WHERE id=$customer");
        }
    }

    public function test_invoice_snapshot(): void
    {
        $this->withOrder(function (PDO $db, int $id, int $actor) {
            $path = "work-orders/$id/invoice";
            $body = ['actor_id' => $actor, 'promotion' => PromotionCode::SaveFive->value];
            $lines = [['name' => 'Fit', 'amount_cents' => 100], ['name' => 'Belt', 'amount_cents' => 50, 'kind' => LineKind::Part->value, 'quantity' => 2]];
            $update = $db->prepare('UPDATE work_orders SET estimate = ? WHERE id = ?');
            $update->execute([json_encode($lines), $id]);
            $this->api(Request::METHOD_POST, $path, 422, $body);
            $db->exec("UPDATE work_orders SET insured = false WHERE id = $id");
            $broken = $lines;
            $broken[1]['name'] = null;
            $update->execute([json_encode($broken), $id]);
            try {
                (new GenerateInvoice(new InvoiceRepository, new CalculatePrice))->execute($id, $actor, $body['promotion']);
                self::fail('Expected a line constraint violation.');
            } catch (PDOException $e) {
                self::assertSame(SqlState::NotNullViolation->value, $e->getCode());
            }
            self::assertSame(0, $db->query("SELECT count(*) FROM invoices WHERE work_order_id = $id")->fetchColumn());
            $update->execute([json_encode($lines), $id]);
            $invoice = $this->api(Request::METHOD_POST, $path, 201, $body);
            $url = 'invoices/'.$invoice['id'];
            self::assertSame(200, $invoice['subtotal_cents']);
            self::assertSame(29, $invoice['discount_cents']);
            self::assertSame(17, $invoice['tax_cents']);
            self::assertSame(188, $invoice['total_cents']);
            self::assertSame(100, $invoice['lines'][1]['line_total_cents']);
            self::assertSame(20, $invoice['discounts']['membership']);
            self::assertSame(9, $invoice['discounts']['promotion']);
            self::assertSame(['Fit', 'Belt'], array_column($invoice['lines'], 'description'));
            $lines[1]['name'] = 'Changed';
            $lines[1]['quantity'] = 3;
            $lines[1]['amount_cents'] = 999;
            $update->execute([json_encode($lines), $id]);
            self::assertSame($invoice, $this->api(Request::METHOD_GET, $url, 200));
            $this->api(Request::METHOD_POST, $path, 409, $body);
            $this->api(Request::METHOD_POST, "$url/void", 422, ['actor_id' => $actor]);
            $void = ['reason' => 'Incorrect estimate', 'actor_id' => $actor];
            $this->api(Request::METHOD_POST, "$url/void", 403, $void, $this->session(StaffRole::Receptionist));
            $voided = $this->api(Request::METHOD_POST, "$url/void", 200, $void);
            self::assertSame($void['reason'], $voided['void_reason']);
            self::assertSame($this->sessions[StaffRole::Admin->value][1], $voided['voided_by']);
            self::assertNotNull($voided['voided_at']);
            self::assertSame($invoice['lines'], $voided['lines']);
            $this->api(Request::METHOD_POST, "$url/void", 409, $void);
            self::assertSame($voided, $this->api(Request::METHOD_GET, $url, 200));
            $this->api(Request::METHOD_POST, $path, 409, $body);
        });
    }

    public function test_invoice_order_guards_and_duplicate_race(): void
    {
        $this->withOrder(function (PDO $db, int $id) {
            $path = "work-orders/$id/invoice";
            $estimate = json_encode([['name' => 'Fit', 'amount_cents' => 100]]);
            $db->prepare('UPDATE work_orders SET estimate = ?, status = ? WHERE id = ?')->execute([$estimate, WorkOrderStatus::Draft->value, $id]);
            $this->api(Request::METHOD_POST, $path, 409, ['actor_id' => 1]);
            $db->prepare('UPDATE work_orders SET status = ? WHERE id = ?')->execute([WorkOrderStatus::WaitingForPayment->value, $id]);
            $db->exec("INSERT INTO work_order_paid_invoices(work_order_id, invoice_ref) VALUES ($id, 'race-$id')");
            try {
                $this->api(Request::METHOD_POST, $path, 409, ['actor_id' => 1]);
                self::assertSame(0, $db->query("SELECT count(*) FROM invoices WHERE work_order_id=$id")->fetchColumn());
            } finally {
                $db->exec("DELETE FROM work_order_paid_invoices WHERE work_order_id=$id; DELETE FROM outbox_messages WHERE payload->>'invoice_ref'='race-$id'");
            }
            $this->raceGeneration($db, $id);
            self::assertSame(1, $db->query("SELECT count(*) FROM invoices WHERE work_order_id=$id")->fetchColumn());
        });
    }

    private function raceGeneration(PDO $db, int $id): void
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $request = Illuminate\Http\Request::create('/api/work-orders/'.$argv[1].'/invoice', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.trim(stream_get_contents(STDIN)), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $argv[2]);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            exit(match ($response->getStatusCode()) { 201 => 0, 409 => 2, default => 1 });
            PHP;
        $workers = [];
        $db->beginTransaction();
        try {
            $db->query("SELECT id FROM work_orders WHERE id=$id FOR UPDATE");
            for ($worker = 0; $worker < 2; $worker++) {
                $workers[] = proc_open([PHP_BINARY, '-r', $script, (string) $id, '{}'], [0 => ['pipe', 'r']], $pipes, dirname(__DIR__));
                fwrite($pipes[0], $this->session());
                fclose($pipes[0]);
            }
            for ($i = 0; $i < 400; $i++) {
                $db->exec('SELECT pg_stat_clear_snapshot()');
                $waiting = $db->query("SELECT count(*) FROM pg_stat_activity WHERE datname=current_database() AND wait_event_type='Lock' AND query LIKE 'SELECT w.%FROM work_orders w%FOR UPDATE OF w%'")->fetchColumn();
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

    public function test_invoice_error_responses(): void
    {
        $this->api(Request::METHOD_GET, 'invoices/'.PHP_INT_MAX, 404);
        $path = 'work-orders/'.PHP_INT_MAX.'/invoice';
        $this->api(Request::METHOD_POST, $path, 422);
        $this->api(Request::METHOD_POST, $path, 404, ['actor_id' => 1]);
    }
}
