<?php

namespace App;

enum StaffRole: string
{
    case Admin = 'ADMIN';
    case Manager = 'MANAGER';
    case Receptionist = 'RECEPTIONIST';
    case Mechanic = 'MECHANIC';
}
