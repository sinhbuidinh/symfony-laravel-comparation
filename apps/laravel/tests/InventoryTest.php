<?php

use App\InventoryRepository;
use App\StockOperation;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class InventoryTest extends TestCase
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

    public function test_stock_lifecycle(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(8));
        $actor = random_int(10000000, 99999999);
        $customer = $this->api('POST', 'customers', 201, ['name' => 'Alice', 'phone' => '12345', 'email' => $token.'@example.org'])['id'];
        try {
            $vehicle = $this->api('POST', "customers/$customer/vehicles", 201, ['plate_number' => substr($token, 0, 10), 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            $orders = $db->query("INSERT INTO work_orders(vehicle_id, created_by, status)
                VALUES ($vehicle, $actor, 'WAITING_FOR_PAYMENT'), ($vehicle, $actor, 'WAITING_FOR_PAYMENT') RETURNING id")->fetchAll(PDO::FETCH_COLUMN);
            $part = ['sku' => $token, 'name' => 'Belt', 'unit' => 'piece'];
            $id = $this->api('POST', 'spare-parts', 201, $part)['id'];
            $path = "spare-parts/$id";
            $this->api('POST', 'spare-parts', 409, $part);
            self::assertSame('Fan belt', $this->api('PATCH', $path, 200, ['name' => 'Fan belt'])['name']);
            $this->api('POST', "$path/receive", 422, ['quantity' => 1]);
            $this->api('POST', "$path/receive", 200, ['quantity' => 1, 'idempotency_key' => $token]);
            $this->race($db, $id, array_map(fn ($order) => ['reserve', [
                'quantity' => 1, 'work_order_id' => $order, 'idempotency_key' => $token.'-'.$order,
            ]], $orders), [0, 2]);
            $entry = $this->api('GET', "$path/ledger", 200)[1];
            $ref = ['reservation_id' => $entry['reservation_id']];
            $release = $ref + ['idempotency_key' => $token.'release'];
            $released = $this->api('POST', "$path/release", 200, $release);
            self::assertSame($released, $this->api('POST', "$path/release", 200, $release));
            $this->api('POST', "$path/release", 409, $ref + ['idempotency_key' => $token.'again']);
            self::assertSame(1, $this->api('GET', "$path/balance", 200)['available']);
            $reserved = $this->api('POST', "$path/reserve", 200, ['quantity' => 1, 'work_order_id' => $orders[0], 'idempotency_key' => $token.'hold']);
            $unit = ['reservation_id' => $reserved['reservation_id'], 'quantity' => 1];
            $consume = $unit + ['idempotency_key' => $token.'consume'];
            $result = $this->api('POST', "$path/consume", 200, $consume);
            self::assertSame($result, $this->api('POST', "$path/consume", 200, $consume));
            $this->api('POST', "$path/return", 409, $consume);
            $this->api('POST', "$path/return", 200, $unit + ['idempotency_key' => $token.'return']);
            $this->api('POST', "$path/return", 409, $unit + ['idempotency_key' => $token.'extra']);
            $this->failLedgerInsert($id, $token);
            $ledger = $this->api('GET', "$path/ledger", 200);
            $balance = $this->api('GET', "$path/balance", 200);
            self::assertCount(6, $ledger);
            self::assertSame(6, $balance['version']);
            self::assertSame(array_sum(array_column($ledger, 'quantity_delta')), $balance['quantity']);
            self::assertSame(array_sum(array_column($ledger, 'reserved_delta')), $balance['reserved']);
            self::assertSame(1, $balance['available']);

            $this->api('POST', "$path/receive", 200, ['quantity' => 1, 'idempotency_key' => $token.'more']);
            $hold = $this->api('POST', "$path/reserve", 200, ['quantity' => 2, 'work_order_id' => $orders[1], 'idempotency_key' => $token.'pair']);
            $one = ['quantity' => 1, 'reservation_id' => $hold['reservation_id']];
            $this->api('POST', "$path/consume", 200, $one + ['idempotency_key' => $token.'first']);
            $this->race($db, $id, [
                ['consume', $one + ['idempotency_key' => $token.'second']],
                ['return', $one + ['idempotency_key' => $token.'back']],
            ], [0, 0]);
            $balance = $this->api('GET', "$path/balance", 200);
            self::assertSame(1, $balance['quantity']);
            self::assertSame(0, $balance['reserved']);
            $this->api('POST', "$path/return", 409, ['quantity' => 2, 'idempotency_key' => $token.'both'] + $one);
        } finally {
            if (isset($id)) {
                $db->exec("DELETE FROM inventory_transactions WHERE spare_part_id=$id;
                    DELETE FROM inventory_reservations WHERE spare_part_id=$id;
                    DELETE FROM inventory_balances WHERE spare_part_id=$id;
                    DELETE FROM spare_parts WHERE id=$id");
            }
            if (isset($vehicle)) {
                $db->exec("DELETE FROM work_orders WHERE vehicle_id=$vehicle; DELETE FROM vehicles WHERE id=$vehicle");
            }
            $db->exec("DELETE FROM customers WHERE id=$customer");
        }
    }

    private function failLedgerInsert(int $id, string $token): void
    {
        $repository = new InventoryRepository;
        $connection = (new ReflectionProperty($repository, 'db'))->getValue($repository);
        // Shadow the ledger on this connection only.
        $connection->exec('CREATE TEMP TABLE inventory_transactions (LIKE public.inventory_transactions INCLUDING ALL, CHECK (false))');
        try {
            $repository->stock($id, StockOperation::Receive, (object) ['quantity' => 9, 'idempotency_key' => $token.'fail']);
            self::fail('Expected ledger constraint failure.');
        } catch (PDOException $e) {
            self::assertSame('23514', $e->getCode());
        } finally {
            $connection->exec('DROP TABLE pg_temp.inventory_transactions');
        }
    }

    private function race(PDO $db, int $id, array $commands, array $expected): void
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            try {
                (new App\InventoryRepository)->stock((int) $argv[1], App\StockOperation::from($argv[2]), json_decode($argv[3]));
            } catch (DomainException) {
                exit(2);
            }
            PHP;
        $workers = [];
        $db->beginTransaction();
        try {
            $db->query("SELECT * FROM inventory_balances WHERE spare_part_id=$id FOR UPDATE");
            foreach ($commands as [$type, $command]) {
                $workers[] = proc_open([PHP_BINARY, '-r', $script, (string) $id, $type, json_encode($command)], [], $pipes, dirname(__DIR__));
            }
            for ($i = 0; $i < 200; $i++) {
                $db->exec('SELECT pg_stat_clear_snapshot()');
                if ($db->query("SELECT count(*) FROM pg_stat_activity WHERE wait_event_type='Lock' AND query LIKE 'SELECT b.%inventory_balances%'")->fetchColumn() >= 2) {
                    break;
                }
                usleep(25000);
            }
        } finally {
            $db->rollBack();
        }
        $statuses = array_map('proc_close', $workers);
        sort($statuses);
        self::assertLessThan(200, $i);
        self::assertSame($expected, $statuses);
    }
}
