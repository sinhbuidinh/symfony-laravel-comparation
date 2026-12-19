<?php

namespace App\Pricing\Domain\Enum;

enum LineKind: string
{
    case Labor = 'labor';
    case Part = 'part';
}
