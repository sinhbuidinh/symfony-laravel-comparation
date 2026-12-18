<?php

namespace App\Inventory\Application\Export;

use App\Inventory\Application\Contract\InventoryExportSource;
use App\Inventory\Application\Contract\InventoryWriter;

final class ExportInventory
{
    public function __construct(private InventoryExportSource $source, private InventoryWriter $writer) {}

    public function export($output): void
    {
        $this->writer->write($this->source->inventoryRows(), $output);
    }
}
