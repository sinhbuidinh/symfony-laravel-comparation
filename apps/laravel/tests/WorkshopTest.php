<?php

use App\Booking;
use App\BookingRepository;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class WorkshopTest extends TestCase
{
    private function api(string $method, string $path, int $status, array $body = []): array
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $kernel = $app->make(Kernel::class);
        $request = Request::create('/api/'.$path, $method, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertSame($status, $response->getStatusCode(), $method.' '.$path.' '.$response->getContent());

        return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_booking_lifecycle(): void
    {
        $dsn = 'pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE');
        $db = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(6));
        $service = $db->query("INSERT INTO services(code,name) VALUES ('$token','Inspection') RETURNING id")->fetchColumn();
        $mechanic = $db->query("INSERT INTO mechanics(name) VALUES ('$token') RETURNING id")->fetchColumn();
        $customer = $this->api('POST', 'customers', 201, ['name' => 'Alice', 'phone' => '12345', 'email' => $token.'@example.org'])['id'];
        try {
            $vehicle = $this->api('POST', "customers/$customer/vehicles", 201, ['plate_number' => $token, 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            $base = ['customer_id' => $customer, 'vehicle_id' => $vehicle, 'service_id' => $service, 'mechanic_id' => $mechanic];
            $slot = ['starts_at' => '2030-01-01T09:00:00Z', 'ends_at' => '2030-01-01T10:00:00Z'];
            $next = ['starts_at' => $slot['ends_at'], 'ends_at' => '2030-01-01T11:00:00Z'];
            $url = "mechanics/$mechanic/availability?".http_build_query($slot);
            self::assertTrue($this->api('GET', $url, 200)['available']);
            $this->api('POST', 'bookings', 422, ['customer_id' => $customer + 1] + $base + $slot);
            $this->api('POST', 'bookings', 422, ['ends_at' => $slot['starts_at']] + $base + $slot);
            $this->api('POST', 'bookings', 422, ['starts_at' => 'tomorrow'] + $base + $slot);
            $this->api('POST', 'bookings', 422, ['mechanic_id' => $mechanic + 10000] + $base + $slot);
            $first = $this->api('POST', 'bookings', 201, $base + $slot);
            $id = $first['id'];
            self::assertSame($first, $this->api('GET', "bookings/$id", 200));
            self::assertFalse($this->api('GET', $url, 200)['available']);
            $this->api('POST', 'bookings', 409, $base + $slot);
            $second = $this->api('POST', 'bookings', 201, $base + $next)['id'];
            $this->api('POST', "bookings/$id/reschedule", 409, $next);
            $this->api('POST', "bookings/$second/cancel", 422, ['reason' => ' ']);
            $this->api('POST', "bookings/$second/cancel", 200, ['reason' => 'Unavailable']);
            $this->api('POST', "bookings/$second/reschedule", 409, $slot);
            $this->api('POST', "bookings/$id/reschedule", 200, $next);
            self::assertTrue($this->api('GET', $url, 200)['available']);
            $result = $this->api('GET', "bookings?date=2030-01-01&status=active&customer_id=$customer&mechanic_id=$mechanic&per_page=1", 200);
            self::assertSame(1, $result['meta']['total']);
            self::assertSame($id, $result['data'][0]['id']);
            $this->api('GET', 'bookings?date=2030-02-30', 422);
            $this->api('GET', 'bookings/'.PHP_INT_MAX, 404);
            self::assertSame(2, $db->query("SELECT count(*) FROM booking_histories WHERE booking_id=$id")->fetchColumn());
            self::assertSame(3, $db->query("SELECT count(*) FROM outbox_messages WHERE payload->>'service_id'='$service'")->fetchColumn());

            $repo = new BookingRepository;
            try {
                $repo->transaction(function () use ($repo, $base, $slot) {
                    $repo->save(new Booking($base + $slot + ['status' => 'active']));
                    throw new RuntimeException('history failure');
                });
                self::fail();
            } catch (RuntimeException $e) {
                self::assertSame('history failure', $e->getMessage());
            }
            self::assertTrue($this->api('GET', $url, 200)['available']);
            $this->assertConcurrentWritesBlocked($db, $dsn, $id, $second);
            $unassigned = $this->api('POST', 'bookings', 201, ['mechanic_id' => null] + $base + $next);
            self::assertNull($unassigned['mechanic_id']);
            $this->api('POST', "bookings/$id/reschedule", 200, array_intersect_key($unassigned, $slot));
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $db->exec("DELETE FROM outbox_messages WHERE payload->>'service_id'='$service';
                DELETE FROM booking_histories WHERE booking_id IN (SELECT id FROM bookings WHERE service_id=$service);
                DELETE FROM bookings WHERE service_id=$service;
                DELETE FROM vehicles WHERE customer_id=$customer;
                DELETE FROM customers WHERE id=$customer;
                DELETE FROM services WHERE id=$service;
                DELETE FROM mechanics WHERE id=$mechanic");
        }
    }

    private function assertConcurrentWritesBlocked(PDO $db, string $dsn, int $id, int $second): void
    {
        $other = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $other->exec("SET lock_timeout='150ms'");
        $insert = "INSERT INTO bookings(customer_id,vehicle_id,service_id,mechanic_id,starts_at,ends_at,status)
            SELECT customer_id,vehicle_id,service_id,mechanic_id,'2030-01-01 12:00Z','2030-01-01 13:00Z','active' FROM bookings WHERE id=$id";
        $move = "UPDATE bookings SET starts_at='2030-01-01 12:00Z',ends_at='2030-01-01 13:00Z' WHERE id=";
        $db->exec("UPDATE bookings SET status='active',starts_at='2030-01-01 14:00Z',ends_at='2030-01-01 15:00Z' WHERE id=$second");
        $races = [
            [$insert, $insert],
            [$move.$id, $move.$second],
            ["UPDATE bookings SET status='cancelled' WHERE id=$id", "SELECT * FROM bookings WHERE id=$id FOR UPDATE"],
        ];
        foreach ($races as [$first, $competing]) {
            $db->beginTransaction();
            $db->exec($first);
            try {
                $other->exec($competing);
                self::fail('Concurrent write should wait for the first transaction');
            } catch (PDOException $e) {
                self::assertSame('55P03', $e->getCode());
            } finally {
                $db->rollBack();
            }
        }
    }

    public function test_customer_and_vehicle_lifecycle(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(6));
        $email = $token.'@example.org';
        $other = 'b'.$email;
        $customer = ['name' => 'Alice', 'email' => ' '.strtoupper($email).' ', 'phone' => '12345'];
        $vehicle = ['plate_number' => 'ab- '.$token.'.1', 'make' => 'Honda', 'model' => 'City', 'year' => 2020];
        try {
            $this->api('POST', 'customers', 422, ['name' => 'Test']);
            $this->api('POST', 'customers', 422, ['email' => 'bad'] + $customer);
            $first = $this->api('POST', 'customers', 201, $customer);
            self::assertSame($email, $first['email']);
            self::assertArrayNotHasKey('created_at', $first);
            $path = 'customers/'.$first['id'];
            self::assertSame($first, $this->api('GET', $path, 200));
            $this->api('POST', 'customers', 409, ['email' => $email] + $customer);
            $second = $this->api('POST', 'customers', 201, ['email' => $other] + $customer);
            $this->api('PATCH', $path, 409, ['email' => $other]);
            self::assertSame(array_replace($first, ['name' => 'Alice '.$token]), $this->api('PATCH', $path, 200, ['name' => 'Alice '.$token]));
            self::assertSame($second, $this->api('GET', "customers?q=$token&page=2&per_page=1", 200)['data'][0]);
            self::assertSame([$first['id']], array_column($this->api('GET', "customers?q=alice%20$token", 200)['data'], 'id'));
            $this->api('GET', 'customers?page=0', 422);
            $this->api('GET', 'customers/0', 404);
            $this->api('GET', 'vehicles/9223372036854775807', 404);
            $this->api('POST', 'customers/9223372036854775807/vehicles', 404, $vehicle);
            $list = $path.'/vehicles';
            $this->api('POST', $list, 422, ['year' => 1800] + $vehicle);
            $car = $this->api('POST', $list, 201, $vehicle);
            self::assertSame('AB'.strtoupper($token).'1', $car['plate_number']);
            $detail = 'vehicles/'.$car['id'];
            self::assertSame($car, $this->api('GET', $detail, 200));
            $secondList = 'customers/'.$second['id'].'/vehicles';
            $this->api('POST', $secondList, 409, ['plate_number' => $car['plate_number']] + $vehicle);
            self::assertSame([], $this->api('GET', $secondList, 200)['data']);
            $next = $this->api('POST', $list, 201, ['plate_number' => $token] + $vehicle);
            self::assertSame([$next], $this->api('GET', $list.'?per_page=1&page=2', 200)['data']);
            $this->api('PATCH', $detail, 409, ['plate_number' => $token]);
            $this->api('PATCH', $detail, 422, ['customer_id' => $second['id']]);
            self::assertSame(array_replace($car, ['year' => 2021]), $this->api('PATCH', $detail, 200, ['year' => 2021]));
            try {
                $db->prepare('DELETE FROM customers WHERE id=?')->execute([$first['id']]);
                self::fail('Expected restricted deletion');
            } catch (PDOException $e) {
                self::assertSame('23503', $e->getCode());
            }
        } finally {
            $db->prepare('DELETE FROM vehicles WHERE customer_id IN (SELECT id FROM customers WHERE email IN (?,?))')->execute([$email, $other]);
            $db->prepare('DELETE FROM customers WHERE email IN (?,?)')->execute([$email, $other]);
        }
    }
}
