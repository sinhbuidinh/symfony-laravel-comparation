<?php

namespace App;

enum AuditAction: string
{
    case Register = 'register';
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
}
