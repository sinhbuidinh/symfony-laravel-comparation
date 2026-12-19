<?php

namespace App\Inventory\Domain\Enum;

enum StockOperation: string
{
    case Receive = 'receive';
    case Reserve = 'reserve';
    case Consume = 'consume';
    case Release = 'release';
    case Return = 'return';
}
