<?php

namespace App\Inventory\Domain\Enum;

enum StockOperation: string
{
    public const PATTERN = self::Receive->value.'|'.self::Reserve->value.'|'.self::Consume->value.'|'.self::Release->value.'|'.self::Return->value;

    case Receive = 'receive';
    case Reserve = 'reserve';
    case Consume = 'consume';
    case Release = 'release';
    case Return = 'return';
}
