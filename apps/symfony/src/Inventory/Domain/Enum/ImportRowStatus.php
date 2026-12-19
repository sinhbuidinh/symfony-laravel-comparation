<?php

namespace App\Inventory\Domain\Enum;

enum ImportRowStatus: string
{
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
}
