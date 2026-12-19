<?php

namespace App\Inventory\Application\Contract;

interface StockQueryInterface
{
    public function balance(int $id): array;

    public function ledger(int $id): array;
}
