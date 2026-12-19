<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\StaffIdentity;
use Symfony\Component\Security\Core\User\UserInterface;

final class Staff implements UserInterface
{
    public function __construct(public readonly StaffIdentity $identity) {}

    public function getUserIdentifier(): string
    {
        return $this->identity->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_'.$this->identity->role->value];
    }

    public function eraseCredentials(): void {}
}
