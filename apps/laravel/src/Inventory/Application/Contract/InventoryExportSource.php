<?php

namespace App\Inventory\Application\Contract;

interface InventoryExportSource
{
    public function inventoryRows(): iterable;
}
