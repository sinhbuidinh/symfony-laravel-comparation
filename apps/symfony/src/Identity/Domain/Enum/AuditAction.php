<?php

namespace App\Identity\Domain\Enum;

enum AuditAction: string
{
    case Register = 'register';
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
}
