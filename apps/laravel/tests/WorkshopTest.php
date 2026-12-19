<?php

use App\Booking\Domain\Booking;
use App\Booking\Domain\BookingInterval;
use App\Booking\Domain\Enum\BookingAction;
use App\Booking\Domain\Enum\BookingStatus;
use App\Booking\Infrastructure\Persistence\BookingRepository;
use App\Identity\Domain\Enum\AuditAction;
use App\Identity\Domain\Enum\StaffRole;
use App\Shared\Infrastructure\SqlState;
use App\Workshop\Domain\ProfileRules;
use App\Workshop\Infrastructure\Persistence\ProfileLookup;
use App\Workshop\Presentation\Http\ProfileInput;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/StaffFixture.php';
#[RunTestsInSeparateProcesses]
final class WorkshopTest extends TestCase
{
    use StaffFixture;

    public function test_pagination_limits(): void
    {
        self::assertSame(['', 1, 20], ProfileInput::pagination([]));
        self::assertSame(['', 2147483647, 100], ProfileInput::pagination(['page' => '2147483647', 'per_page' => '100']));
        $this->expectException(InvalidArgumentException::class);
        ProfileInput::pagination(['per_page' => '101']);
    }

    private function api(string $method, string $path, int $status, array $body = [], string $token = ''): array
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $kernel = $app->make(Kernel::class);
        $token = $token === 'anonymous' ? '' : ($token ?: $this->session());
        $request = Request::create('/api/'.$path, $method, [], [], [], ['HTTP_AUTHORIZATION' => $token ? 'Bearer '.$token : '', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
        if ($token === '') {
            $request->headers->remove('Authorization');
        }
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        self::assertSame($status, $response->getStatusCode(), $method.' '.$path.' '.$response->getContent());

        return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_mechanic_registration_and_session_restrictions(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $name = bin2hex(random_bytes(8));
        $id = $db->query("INSERT INTO mechanics(name, active) VALUES ('$name', false) RETURNING id")->fetchColumn();
        $data = ['email' => $name.'@example.org', 'role' => StaffRole::Mechanic->value, 'password' => bin2hex(random_bytes(16)), 'mechanic_id' => $id];
        try {
            $this->api(Request::METHOD_POST, 'auth/register', 422, $data);
            $db->exec("UPDATE mechanics SET active=true WHERE id=$id");
            $profile = $this->api(Request::METHOD_POST, 'auth/register', 201, $data);
            $this->sessions['created'] = ['', $profile['id']];
            $this->api(Request::METHOD_POST, 'auth/register', 422, ['email' => 'other'.$data['email']] + $data);
            $first = $this->api(Request::METHOD_POST, 'auth/login', 200, $data, 'anonymous')['token'];
            $second = $this->api(Request::METHOD_POST, 'auth/login', 200, $data, 'anonymous')['token'];
            $this->api(Request::METHOD_POST, 'auth/logout', 200, [], $first);
            $this->api(Request::METHOD_GET, 'auth/me', 401, [], $first);
            self::assertSame($profile, $this->api(Request::METHOD_GET, 'auth/me', 200, [], $second));
            $this->api(Request::METHOD_GET, 'work-orders/invalid', 403, [], $second);
            $this->api(Request::METHOD_POST, 'work-orders', 403, [], $second);
            $db->exec("UPDATE mechanics SET active=false WHERE id=$id");
            $this->api(Request::METHOD_GET, 'auth/me', 401, [], $second);
            $this->api(Request::METHOD_POST, 'auth/login', 401, $data, 'anonymous');
        } finally {
            $db->exec("DELETE FROM staff_users WHERE mechanic_id=$id; DELETE FROM mechanics WHERE id=$id");
        }
    }

    public function test_security(): void
    {
        $this->api(Request::METHOD_GET, 'customers', 401, [], 'anonymous');
        $this->api(Request::METHOD_GET, 'work-orders', 401, [], 'invalid');
        $this->api(Request::METHOD_POST, 'auth/login', 401, [], 'anonymous');
        $this->api(Request::METHOD_POST, 'bookings', 422);
        $this->api(Request::METHOD_GET, 'bookings/invalid', 422);
        $data = ['email' => bin2hex(random_bytes(8)).'@example.org', 'role' => StaffRole::Receptionist->value, 'password' => bin2hex(random_bytes(16))];
        $this->api(Request::METHOD_POST, 'auth/register', 403, $data, $this->session(StaffRole::Manager));
        $this->api(Request::METHOD_POST, 'auth/register', 422, ['role' => 'UNKNOWN'] + $data);
        $user = $this->api(Request::METHOD_POST, 'auth/register', 201, $data);
        $this->sessions['created'] = ['', $user['id']];
        $this->api(Request::METHOD_POST, 'auth/register', 422, $data);
        self::assertSame(['id', 'email', 'role', 'mechanic_id'], array_keys($user));
        $this->api(Request::METHOD_POST, 'auth/login', 401, ['password' => 'incorrect'] + $data, 'anonymous');
        $login = $this->api(Request::METHOD_POST, 'auth/login', 200, $data, 'anonymous');
        self::assertSame(['token', 'expires_at'], array_keys($login));
        $token = $login['token'];
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $session = $db->prepare('SELECT token_hash FROM staff_sessions WHERE user_id=?');
        $session->execute([$user['id']]);
        self::assertSame(hash('sha256', $token), $session->fetchColumn());
        self::assertSame($user, $this->api(Request::METHOD_GET, 'auth/me', 200, [], $token));
        $this->api(Request::METHOD_POST, 'auth/register', 403, $data, $token);
        $this->api(Request::METHOD_GET, 'work-orders', 200, [], $token);
        $this->api(Request::METHOD_POST, 'auth/logout', 200, [], $token);
        $this->api(Request::METHOD_GET, 'auth/me', 401, [], $token);
        $audit = $db->prepare('SELECT action FROM security_audit WHERE actor_id=? OR subject_id=? ORDER BY id');
        $audit->execute([$user['id'], $user['id']]);
        self::assertSame([AuditAction::Register->value, AuditAction::LoginFailed->value, AuditAction::Login->value, AuditAction::Logout->value], $audit->fetchAll(PDO::FETCH_COLUMN));
        $db->exec('UPDATE staff_sessions SET expires_at=now() WHERE user_id='.$this->sessions[StaffRole::Admin->value][1]);
        $this->api(Request::METHOD_GET, 'auth/me', 401);
    }

    public function test_booking_lifecycle(): void
    {
        $dsn = 'pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE');
        $db = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $token = bin2hex(random_bytes(6));
        $service = $db->query("INSERT INTO services(code,name) VALUES ('$token','Inspection') RETURNING id")->fetchColumn();
        $mechanic = $db->query("INSERT INTO mechanics(name) VALUES ('$token') RETURNING id")->fetchColumn();
        $customer = $this->api(Request::METHOD_POST, 'customers', 201, ['name' => 'Alice', 'phone' => '12345', 'email' => $token.'@example.org'])['id'];
        try {
            $vehicle = $this->api(Request::METHOD_POST, "customers/$customer/vehicles", 201, ['plate_number' => $token, 'make' => 'Honda', 'model' => 'City', 'year' => 2020])['id'];
            $base = ['customer_id' => $customer, 'vehicle_id' => $vehicle, 'service_id' => $service, 'mechanic_id' => $mechanic];
            $slot = ['starts_at' => '2030-01-01T09:00:00Z', 'ends_at' => '2030-01-01T10:00:00Z'];
            $next = ['starts_at' => $slot['ends_at'], 'ends_at' => '2030-01-01T11:00:00Z'];
            $url = "mechanics/$mechanic/availability?".http_build_query($slot);
            self::assertTrue($this->api(Request::METHOD_GET, $url, 200)['available']);
            $this->api(Request::METHOD_POST, 'bookings', 422, ['customer_id' => $customer + 1] + $base + $slot);
            $this->api(Request::METHOD_POST, 'bookings', 422, ['ends_at' => $slot['starts_at']] + $base + $slot);
            $this->api(Request::METHOD_POST, 'bookings', 422, ['starts_at' => 'tomorrow'] + $base + $slot);
            $this->api(Request::METHOD_POST, 'bookings', 422, ['mechanic_id' => $mechanic + 10000] + $base + $slot);
            $first = $this->api(Request::METHOD_POST, 'bookings', 201, $base + $slot);
            $id = $first['id'];
            self::assertSame($first, $this->api(Request::METHOD_GET, "bookings/$id", 200));
            self::assertFalse($this->api(Request::METHOD_GET, $url, 200)['available']);
            $this->api(Request::METHOD_POST, 'bookings', 409, $base + $slot);
            $second = $this->api(Request::METHOD_POST, 'bookings', 201, $base + $next)['id'];
            $this->api(Request::METHOD_POST, "bookings/$id/".BookingAction::Reschedule->value, 409, $next);
            $this->api(Request::METHOD_POST, "bookings/$second/".BookingAction::Cancel->value, 422, ['reason' => ' ']);
            $this->api(Request::METHOD_POST, "bookings/$second/".BookingAction::Cancel->value, 200, ['reason' => 'Unavailable']);
            $this->api(Request::METHOD_POST, "bookings/$second/".BookingAction::Reschedule->value, 409, $slot);
            $this->api(Request::METHOD_POST, "bookings/$id/".BookingAction::Reschedule->value, 200, $next);
            self::assertTrue($this->api(Request::METHOD_GET, $url, 200)['available']);
            $this->api(Request::METHOD_POST, "bookings/$second/reschedule", 409, ['starts_at' => 'bad']);
            $result = $this->api(Request::METHOD_GET, 'bookings?date=2030-01-01&status='.BookingStatus::Active->value."&customer_id=$customer&mechanic_id=$mechanic&per_page=1", 200);
            self::assertSame(1, $result['meta']['total']);
            self::assertSame($id, $result['data'][0]['id']);
            $this->api(Request::METHOD_GET, 'bookings?date=2030-02-30', 422);
            $this->api(Request::METHOD_GET, 'bookings/'.PHP_INT_MAX, 404);
            self::assertSame(2, $db->query("SELECT count(*) FROM booking_histories WHERE booking_id=$id")->fetchColumn());
            self::assertSame(3, $db->query("SELECT count(*) FROM outbox_messages WHERE payload->>'service_id'='$service'")->fetchColumn());

            $repo = new BookingRepository;
            try {
                $repo->transaction(function () use ($repo, $base, $slot) {
                    $interval = new BookingInterval(new DateTimeImmutable($slot['starts_at']), new DateTimeImmutable($slot['ends_at']));
                    $repo->save(Booking::create(
                        $base['customer_id'], $base['vehicle_id'], $base['service_id'], $base['mechanic_id'], $interval,
                    ));
                    throw new RuntimeException('history failure');
                });
                self::fail();
            } catch (RuntimeException $e) {
                self::assertSame('history failure', $e->getMessage());
            }
            self::assertTrue($this->api(Request::METHOD_GET, $url, 200)['available']);
            $history = $db->query("SELECT actor_id, reason, old_status, new_status FROM booking_histories WHERE booking_id=$second ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            self::assertCount(2, $history);
            self::assertSame([
                'actor_id' => $this->sessions[StaffRole::Admin->value][1],
                'reason' => 'Unavailable',
                'old_status' => BookingStatus::Active->value,
                'new_status' => BookingStatus::Cancelled->value,
            ], $history[1]);
            $this->assertConcurrentWritesBlocked($db, $dsn, $id, $second);
            $otherMechanic = $db->query("INSERT INTO mechanics(name) VALUES ('$token') RETURNING id")->fetchColumn();
            $parallel = $this->api(Request::METHOD_POST, 'bookings', 201, [
                'mechanic_id' => $otherMechanic,
                'starts_at' => '2030-01-01T17:00:00.123+07:00',
            ] + $base + $next);
            self::assertSame('2030-01-01T10:00:00.123000Z', $parallel['starts_at']);
            $unassigned = $this->api(Request::METHOD_POST, 'bookings', 201, ['mechanic_id' => null] + $base + $next);
            self::assertNull($unassigned['mechanic_id']);
            $this->api(Request::METHOD_POST, "bookings/$id/".BookingAction::Reschedule->value, 200, array_intersect_key($unassigned, $slot));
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
                DELETE FROM mechanics WHERE name='$token'");
        }
    }

    private function assertConcurrentWritesBlocked(PDO $db, string $dsn, int $id, int $second): void
    {
        $other = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $other->exec("SET lock_timeout='150ms'");
        $active = BookingStatus::Active->value;
        $cancelled = BookingStatus::Cancelled->value;
        $insert = "INSERT INTO bookings(customer_id,vehicle_id,service_id,mechanic_id,starts_at,ends_at,status)
            SELECT customer_id,vehicle_id,service_id,mechanic_id,'2030-01-01 12:00Z','2030-01-01 13:00Z','$active' FROM bookings WHERE id=$id";
        $move = "UPDATE bookings SET starts_at='2030-01-01 12:00Z',ends_at='2030-01-01 13:00Z' WHERE id=";
        $db->exec("UPDATE bookings SET status='$active',starts_at='2030-01-01 14:00Z',ends_at='2030-01-01 15:00Z' WHERE id=$second");
        $races = [
            [$insert, $insert],
            [$move.$id, $move.$second],
            ["UPDATE bookings SET status='$cancelled' WHERE id=$id", "SELECT * FROM bookings WHERE id=$id FOR UPDATE"],
        ];
        foreach ($races as [$first, $competing]) {
            $db->beginTransaction();
            $db->exec($first);
            try {
                $other->exec($competing);
                self::fail('Concurrent write should wait for the first transaction');
            } catch (PDOException $e) {
                self::assertSame(SqlState::LockNotAvailable->value, $e->getCode());
            } finally {
                $db->rollBack();
            }
        }
    }

    public function test_profile_rules_preserve_omissions_and_reject_null(): void
    {
        self::assertSame(['email' => 'a@example.org'], ProfileRules::customer(['email' => ' A@Example.org '], true));
        self::assertSame(['plate_number' => 'AB12'], ProfileRules::vehicle(['plate_number' => ' a.b-1 2 '], true));
        $this->expectException(InvalidArgumentException::class);
        ProfileRules::vehicle(['make' => null], true);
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
            $this->api(Request::METHOD_POST, 'customers', 422, ['name' => 'Test']);
            $this->api(Request::METHOD_POST, 'customers', 422, ['email' => 'bad'] + $customer);
            $first = $this->api(Request::METHOD_POST, 'customers', 201, $customer);
            self::assertSame($email, $first['email']);
            self::assertArrayNotHasKey('created_at', $first);
            $path = 'customers/'.$first['id'];
            self::assertSame($first, $this->api(Request::METHOD_GET, $path, 200));
            $this->api(Request::METHOD_POST, 'customers', 409, ['email' => $email] + $customer);
            $second = $this->api(Request::METHOD_POST, 'customers', 201, ['email' => $other] + $customer);
            $this->api(Request::METHOD_PATCH, $path, 409, ['email' => $other]);
            self::assertSame(array_replace($first, ['name' => 'Alice '.$token]), $this->api(Request::METHOD_PATCH, $path, 200, ['name' => 'Alice '.$token]));
            self::assertSame($second, $this->api(Request::METHOD_GET, "customers?q=$token&page=2&per_page=1", 200)['data'][0]);
            self::assertSame([$first['id']], array_column($this->api(Request::METHOD_GET, "customers?q=alice%20$token", 200)['data'], 'id'));
            $this->api(Request::METHOD_GET, 'customers?page=0', 422);
            $this->api(Request::METHOD_GET, 'customers/0', 404);
            $this->api(Request::METHOD_GET, 'vehicles/9223372036854775807', 404);
            $this->api(Request::METHOD_POST, 'customers/9223372036854775807/vehicles', 404, $vehicle);
            $list = $path.'/vehicles';
            $this->api(Request::METHOD_POST, $list, 422, ['year' => 1800] + $vehicle);
            $car = $this->api(Request::METHOD_POST, $list, 201, $vehicle);
            self::assertSame('AB'.strtoupper($token).'1', $car['plate_number']);
            self::assertTrue(ProfileLookup::ownsVehicle($db, $first['id'], $car['id']));
            self::assertFalse(ProfileLookup::ownsVehicle($db, $second['id'], $car['id']));
            self::assertSame(['id', 'customer_id', 'plate_number', 'make', 'model', 'year'], array_keys($car));
            $this->assertPlateContention($db, $first['id'], $second['id'], $token);
            $detail = 'vehicles/'.$car['id'];
            self::assertSame($car, $this->api(Request::METHOD_GET, $detail, 200));
            $secondList = 'customers/'.$second['id'].'/vehicles';
            $this->api(Request::METHOD_POST, $secondList, 409, ['plate_number' => $car['plate_number']] + $vehicle);
            self::assertSame([], $this->api(Request::METHOD_GET, $secondList, 200)['data']);
            $next = $this->api(Request::METHOD_POST, $list, 201, ['plate_number' => $token] + $vehicle);
            self::assertSame([$next], $this->api(Request::METHOD_GET, $list.'?per_page=1&page=2', 200)['data']);
            $this->api(Request::METHOD_PATCH, $detail, 409, ['plate_number' => $token]);
            $this->api(Request::METHOD_PATCH, $detail, 422, ['customer_id' => $second['id']]);
            $this->api(Request::METHOD_PATCH, $detail, 422, ['make' => null]);
            self::assertSame($car, $this->api(Request::METHOD_GET, $detail, 200));
            self::assertSame(array_replace($car, ['year' => 2021]), $this->api(Request::METHOD_PATCH, $detail, 200, ['year' => 2021]));
            $db->beginTransaction();
            try {
                $db->prepare('DELETE FROM customers WHERE id=?')->execute([$first['id']]);
                self::fail('Expected restricted deletion');
            } catch (PDOException $e) {
                self::assertSame(SqlState::ForeignKeyViolation->value, $e->getCode());
            } finally {
                $db->rollBack();
            }
        } finally {
            $db->prepare('DELETE FROM vehicles WHERE customer_id IN (SELECT id FROM customers WHERE email IN (?,?))')->execute([$email, $other]);
            $db->prepare('DELETE FROM customers WHERE email IN (?,?)')->execute([$email, $other]);
        }
    }

    private function assertPlateContention(PDO $db, int $first, int $second, string $token): void
    {
        $other = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $other->exec("SET lock_timeout='250ms'");
        $sql = "INSERT INTO vehicles(customer_id,plate_number,make,model,year) VALUES (?,?,'Honda','City',2020)";
        $db->beginTransaction();
        try {
            $db->prepare($sql)->execute([$first, ProfileRules::vehicle(['plate_number' => 'r- '.$token], true)['plate_number']]);
            $other->prepare($sql)->execute([$second, ProfileRules::vehicle(['plate_number' => 'R.'.strtoupper($token)], true)['plate_number']]);
            self::fail('Expected the unique index to block a concurrent insert.');
        } catch (PDOException $e) {
            self::assertSame(SqlState::LockNotAvailable->value, $e->getCode());
        } finally {
            $db->rollBack();
        }
    }
}
