<?php

namespace App\Identity\Domain;

use App\Identity\Domain\Enum\StaffRole;

final readonly class StaffIdentity
{
    public function __construct(
        public int $id,
        public string $email,
        public StaffRole $role,
        public ?int $mechanicId,
    ) {}

    public function profile(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role->value,
            'mechanic_id' => $this->mechanicId,
        ];
    }
}
