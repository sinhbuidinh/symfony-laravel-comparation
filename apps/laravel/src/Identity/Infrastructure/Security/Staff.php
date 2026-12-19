<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\StaffIdentity;
use Illuminate\Auth\GenericUser;

final class Staff extends GenericUser
{
    public function __construct(public readonly StaffIdentity $identity)
    {
        parent::__construct($identity->profile());
    }
}
