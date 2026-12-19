<?php

use App\Identity\Domain\Enum\AuditAction;
use App\Identity\Domain\Enum\StaffRole;
use App\Identity\Domain\Registration;
use PHPUnit\Framework\TestCase;

final class IdentityTest extends TestCase
{
    public function test_registration_rules(): void
    {
        $data = ['email' => 'Staff@example.org', 'password' => str_repeat('x', 12), 'role' => StaffRole::Mechanic->value];
        $registration = Registration::from($data + ['mechanic_id' => 1]);
        self::assertSame('staff@example.org', $registration->email);
        self::assertSame(StaffRole::Mechanic, $registration->role);
        foreach ([[], ['mechanic_id' => 0], ['mechanic_id' => '1'], ['mechanic_id' => 1, 'role' => StaffRole::Manager->value], ['mechanic_id' => 1, 'password' => str_repeat('x', 73)], ['mechanic_id' => 1, 'password' => 'short']] as $override) {
            try {
                Registration::from($override + $data);
                self::fail('Invalid registration accepted');
            } catch (InvalidArgumentException $e) {
                self::assertSame('Invalid account details.', $e->getMessage());
            }
        }
    }

    public function test_create_admin_cli(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $schema = 'identity_'.bin2hex(random_bytes(8));
        $db->exec("CREATE SCHEMA $schema");
        try {
            foreach (['staff_users', 'security_audit'] as $table) {
                $db->exec("CREATE TABLE $schema.$table (LIKE public.$table INCLUDING ALL)");
            }
            $password = bin2hex(random_bytes(16));
            $run = static function () use ($schema, $password): array {
                $process = proc_open([PHP_BINARY, '/scripts/create-admin.php', 'admin@example.org'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, ['PGOPTIONS' => "-c search_path=$schema"] + getenv());
                fwrite($pipes[0], $password.PHP_EOL);
                fclose($pipes[0]);
                $out = stream_get_contents($pipes[1]);
                $err = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);

                return [proc_close($process), $out, $err];
            };
            self::assertSame([0, "Created administrator 1\n", ''], $run());
            self::assertSame([1, '', "Bootstrap requires an empty user table and ADMIN role.\n"], $run());
            self::assertSame([['actor_id' => null, 'action' => AuditAction::Register->value, 'subject_id' => 1]], $db->query("SELECT actor_id,action,subject_id FROM $schema.security_audit")->fetchAll(PDO::FETCH_ASSOC));
            $row = $db->query("SELECT role,password_hash FROM $schema.staff_users")->fetch(PDO::FETCH_ASSOC);
            self::assertSame(StaffRole::Admin->value, $row['role']);
            self::assertTrue(password_verify($password, $row['password_hash']));
        } finally {
            $db->exec("DROP SCHEMA $schema CASCADE");
        }
    }
}
