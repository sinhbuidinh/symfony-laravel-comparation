<?php

namespace App\Identity\Application;

use App\Identity\Domain\Enum\StaffRole;
use App\Identity\Domain\StaffIdentity;

final class GetCurrentUser
{
    public function __construct(private SessionStore $sessions) {}

    public function resolveHash(string $digest): ?StaffIdentity
    {
        $row = $this->sessions->resolveHash($digest);

        return $row ? new StaffIdentity($row['id'], $row['email'], StaffRole::from($row['role']), $row['mechanic_id']) : null;
    }
}
