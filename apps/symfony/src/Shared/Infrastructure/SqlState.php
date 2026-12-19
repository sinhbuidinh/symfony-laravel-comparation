<?php

namespace App\Shared\Infrastructure;

enum SqlState: string
{
    case NotNullViolation = '23502';
    case CheckViolation = '23514';
    case LockNotAvailable = '55P03';
    case UniqueViolation = '23505';
    case ForeignKeyViolation = '23503';
    case NumericOverflow = '22003';
    case ExclusionViolation = '23P01';
    case Deadlock = '40P01';
}
