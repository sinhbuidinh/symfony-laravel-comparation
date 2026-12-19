<?php

use App\Identity\Domain\Enum\StaffRole;

trait StaffFixture
{
    private array $sessions = [];

    private function session(StaffRole $role = StaffRole::Admin, ?int $mechanic = null): string
    {
        $key = $role->value.$mechanic;
        if (! isset($this->sessions[$key])) {
            $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
            $token = bin2hex(random_bytes(32));
            $q = $db->prepare("INSERT INTO staff_users(email,password_hash,role,mechanic_id) VALUES (?,'disabled',?,?) RETURNING id");
            $q->execute([substr($token, 0, 16).'@example.org', $role->value, $mechanic]);
            $id = $q->fetchColumn();
            $this->sessions[$key] = [$token, $id];
            $db->prepare('INSERT INTO staff_sessions(token_hash,user_id) VALUES (?,?)')->execute([hash('sha256', $token), $id]);
        }

        return $this->sessions[$key][0];
    }

    protected function tearDown(): void
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        foreach ($this->sessions as [, $id]) {
            $db->prepare('DELETE FROM security_audit WHERE actor_id=? OR subject_id=?')->execute([$id, $id]);
            $db->prepare('DELETE FROM staff_users WHERE id=?')->execute([$id]);
        }
        parent::tearDown();
    }
}
