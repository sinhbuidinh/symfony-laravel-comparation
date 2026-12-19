<?php

namespace App;

use App\Workshop\Infrastructure\Persistence\ProfileLookup;
use InvalidArgumentException;
use PDO;

final class Accounts
{
    private PDO $db;

    public function __construct()
    {
        $this->db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
    }

    private function row(string $sql, array $params): ?array
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);

        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function audit(?int $actor, AuditAction $action, ?int $subject = null): void
    {
        $this->db->prepare('INSERT INTO security_audit(actor_id,action,subject_id) VALUES (?,?,?)')->execute([$actor, $action->value, $subject]);
    }

    public function register(array $data, ?int $actor): array
    {
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;
        $role = is_string($data['role'] ?? null) ? StaffRole::tryFrom($data['role']) : null;
        $id = $data['mechanic_id'] ?? null;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_string($password) || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")
            || $role === null
            || ($role === StaffRole::Mechanic ? (! is_int($id) || $id < 1) : $id !== null)) {
            throw new InvalidArgumentException('Invalid account details.');
        }
        $this->db->beginTransaction();
        try {
            if ($actor === null) {
                $this->db->exec('LOCK TABLE staff_users IN EXCLUSIVE MODE');
                if ($role !== StaffRole::Admin || $this->row('SELECT id FROM staff_users LIMIT 1', [])) {
                    throw new InvalidArgumentException('Bootstrap requires an empty user table and ADMIN role.');
                }
            }
            if ($id && ! ProfileLookup::activeMechanic($this->db, $id)) {
                throw new InvalidArgumentException('Active mechanic required.');
            }
            $user = $this->row('INSERT INTO staff_users(email,password_hash,role,mechanic_id) VALUES(?,?,?,?) ON CONFLICT DO NOTHING RETURNING id,email,role,mechanic_id', [strtolower($email), password_hash($password, PASSWORD_DEFAULT), $role->value, $id]);
            if (! $user) {
                throw new InvalidArgumentException('Account already exists.');
            }
            $this->audit($actor, AuditAction::Register, $user['id']);
            $this->db->commit();

            return $user;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function login(array $data): ?array
    {
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
            return null;
        }
        $user = $this->row('SELECT id,password_hash FROM staff_users u WHERE email=? AND (u.mechanic_id IS NULL OR EXISTS(SELECT 1 FROM mechanics m WHERE m.id=u.mechanic_id AND m.active))', [strtolower($email)]);
        if (! password_verify($password, $user['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.') || ! $user) {
            $this->audit(null, AuditAction::LoginFailed, $user['id'] ?? null);

            return null;
        }
        $token = bin2hex(random_bytes(32));
        $session = $this->row('INSERT INTO staff_sessions(token_hash,user_id) VALUES(?,?) RETURNING expires_at', [hash('sha256', $token), $user['id']]);
        $this->audit($user['id'], AuditAction::Login);

        return ['token' => $token, 'expires_at' => $session['expires_at']];
    }

    public function resolveHash(string $digest): ?Staff
    {
        $row = $this->row('SELECT u.id,u.email,u.role,u.mechanic_id FROM staff_sessions s JOIN staff_users u ON u.id=s.user_id LEFT JOIN mechanics m ON m.id=u.mechanic_id WHERE s.token_hash=? AND s.expires_at>now() AND (u.mechanic_id IS NULL OR m.active)', [$digest]);

        return $row ? new Staff($row) : null;
    }

    public function revoke(string $token): void
    {
        $row = $this->row('DELETE FROM staff_sessions WHERE token_hash=? RETURNING user_id', [hash('sha256', $token)]);
        if ($row) {
            $this->audit($row['user_id'], AuditAction::Logout);
        }
    }
}
