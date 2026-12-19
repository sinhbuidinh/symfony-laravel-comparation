<?php

namespace App\Identity\Infrastructure\Persistence;

use App\Identity\Application\SessionStore;
use App\Identity\Application\StaffStore;
use App\Identity\Domain\Enum\AuditAction;
use App\Identity\Domain\Enum\StaffRole;
use App\Identity\Domain\Registration;
use App\Workshop\Infrastructure\Persistence\ProfileLookup;
use InvalidArgumentException;
use PDO;

final class IdentityRepository implements SessionStore, StaffStore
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

    private function audit(?int $actor, AuditAction $action, ?int $subject = null): void
    {
        $this->db->prepare('INSERT INTO security_audit(actor_id,action,subject_id) VALUES (?,?,?)')->execute([$actor, $action->value, $subject]);
    }

    public function create(Registration $registration, string $hash, ?int $actor): array
    {
        $role = $registration->role;
        $id = $registration->mechanicId;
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
            $user = $this->row('INSERT INTO staff_users(email,password_hash,role,mechanic_id) VALUES(?,?,?,?) ON CONFLICT DO NOTHING RETURNING id,email,role,mechanic_id', [$registration->email, $hash, $role->value, $id]);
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

    public function credentials(string $email): ?array
    {
        return $this->row('SELECT id,password_hash FROM staff_users u WHERE email=? AND (u.mechanic_id IS NULL OR EXISTS(SELECT 1 FROM mechanics m WHERE m.id=u.mechanic_id AND m.active))', [$email]);
    }

    public function failedLogin(?int $subject): void
    {
        $this->audit(null, AuditAction::LoginFailed, $subject);
    }

    public function issue(string $digest, int $userId): string
    {
        $session = $this->row('INSERT INTO staff_sessions(token_hash,user_id) VALUES(?,?) RETURNING expires_at', [$digest, $userId]);
        $this->audit($userId, AuditAction::Login);

        return $session['expires_at'];
    }

    public function resolveHash(string $digest): ?array
    {
        return $this->row('SELECT u.id,u.email,u.role,u.mechanic_id FROM staff_sessions s JOIN staff_users u ON u.id=s.user_id LEFT JOIN mechanics m ON m.id=u.mechanic_id WHERE s.token_hash=? AND s.expires_at>now() AND (u.mechanic_id IS NULL OR m.active)', [$digest]);
    }

    public function revoke(string $digest): void
    {
        $row = $this->row('DELETE FROM staff_sessions WHERE token_hash=? RETURNING user_id', [$digest]);
        if ($row) {
            $this->audit($row['user_id'], AuditAction::Logout);
        }
    }
}
