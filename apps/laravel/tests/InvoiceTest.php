<?php

use App\DiscountType;
use App\InvoiceRepository;
use App\LineKind;
use App\Money;
use App\PricingEngine;
use App\PromotionCode;
use App\SqlState;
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

    public function test_invoice_snapshot(): void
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
                (new InvoiceRepository)->write($id, (object) $body, false);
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
            $lines[1]['amount_cents'] = 999;
            $update->execute([json_encode($lines), $id]);
            self::assertSame($invoice, $this->api(Request::METHOD_GET, $url, 200));
            $this->api(Request::METHOD_POST, $path, 409, $body);
            $this->api(Request::METHOD_POST, "$url/void", 422, ['actor_id' => $actor]);
            $void = ['reason' => 'Incorrect estimate', 'actor_id' => $actor];
            self::assertSame($void['reason'], $this->api(Request::METHOD_POST, "$url/void", 200, $void)['void_reason']);
            $this->api(Request::METHOD_POST, "$url/void", 409, $void);
            $this->api(Request::METHOD_POST, $path, 409, $body);
        } finally {
            if (isset($id)) {
                $db->exec("DELETE FROM invoices WHERE work_order_id=$id; DELETE FROM work_orders WHERE id=$id");
            }
            $db->exec("DELETE FROM vehicles WHERE customer_id=$customer; DELETE FROM customers WHERE id=$customer");
        }
    }

    public function test_invoice_error_responses(): void
    {
        $this->api(Request::METHOD_GET, 'invoices/'.PHP_INT_MAX, 404);
        $path = 'work-orders/'.PHP_INT_MAX.'/invoice';
        $this->api(Request::METHOD_POST, $path, 422);
        $this->api(Request::METHOD_POST, $path, 404, ['actor_id' => 1]);
    }

    public function test_pricing_limits(): void
    {
        $line = (object) ['name' => 'Fit', 'amount_cents' => Money::MAX_CENTS];
        $invalid = [
            [[$line], Money::BASIS_POINTS + 1],
            [[(object) ['name' => 'Fit', 'amount_cents' => 0]], 0],
            [[$line, $line], 0],
        ];
        foreach ($invalid as [$lines, $tax]) {
            try {
                (new PricingEngine)->calculate($lines, false, false, null, $tax);
                self::fail('Invalid pricing input accepted');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_rounding_and_priority(): void
    {
        $engine = new PricingEngine;
        $estimate = [(object) ['name' => 'Fit', 'amount_cents' => 5]];
        self::assertSame(1, $engine->calculate($estimate, false, false, null, 1000)['tax_cents']);
        self::assertSame(0, $engine->calculate($estimate, false, false, null, 999)['tax_cents']);
        self::assertSame([DiscountType::Insurance->value => 1], $engine->calculate($estimate, true, true, null, 0)['discounts']);
        self::assertSame([DiscountType::Membership->value => 1, DiscountType::Promotion->value => 0], $engine->calculate($estimate, true, false, PromotionCode::SaveFive->value, 0)['discounts']);
    }
}
