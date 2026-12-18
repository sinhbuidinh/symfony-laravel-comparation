<?php

namespace App\Inventory\Application\Contract;

interface InventoryReader
{
    public function rows(string $path): iterable;
}
