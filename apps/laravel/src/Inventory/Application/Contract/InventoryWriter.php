<?php

namespace App\Inventory\Application\Contract;

interface InventoryWriter
{
    public function write(iterable $rows, $output): void;
}
