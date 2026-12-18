<?php

namespace App;

use Illuminate\Auth\GenericUser;

final class Staff extends GenericUser
{
    public const REQUEST_ATTRIBUTE = 'staff';

    public readonly StaffRole $role;

    public function __construct(public readonly array $profile)
    {
        $this->role = StaffRole::from($profile['role']);

        parent::__construct($profile);
    }

}
