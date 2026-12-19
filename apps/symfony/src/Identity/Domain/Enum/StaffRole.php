<?php

namespace App\Identity\Domain\Enum;

enum StaffRole: string
{
    case Admin = 'ADMIN';
    case Manager = 'MANAGER';
    case Receptionist = 'RECEPTIONIST';
    case Mechanic = 'MECHANIC';
}
