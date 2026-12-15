<?php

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
