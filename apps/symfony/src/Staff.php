<?php

namespace App;

use Symfony\Component\Security\Core\User\UserInterface;

final class Staff implements UserInterface
{
    public const REQUEST_ATTRIBUTE = 'staff';

    public readonly StaffRole $role;

    public function __construct(public readonly array $profile)
    {
        $this->role = StaffRole::from($profile['role']);
    }

    public function getUserIdentifier(): string
    {
        return $this->profile['email'];
    }

    public function getRoles(): array
    {
        return ['ROLE_'.$this->role->value];
    }

    public function eraseCredentials(): void {}
}
