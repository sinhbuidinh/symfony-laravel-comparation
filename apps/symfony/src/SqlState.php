<?php

namespace App;

enum SqlState: string
{
    case UniqueViolation = '23505';
    case ForeignKeyViolation = '23503';
    case NumericOverflow = '22003';
    case ExclusionViolation = '23P01';
    case Deadlock = '40P01';
}
