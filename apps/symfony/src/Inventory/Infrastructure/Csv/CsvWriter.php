<?php

namespace App\Inventory\Infrastructure\Csv;

use App\Inventory\Application\Contract\InventoryWriter;

final class CsvWriter implements InventoryWriter
{
    public function write(iterable $rows, $output): void
    {
        fputcsv($output, ['sku', 'name', 'unit', 'active', 'quantity', 'reserved', 'available'], ',', '"', '');

        foreach ($rows as $row) {
            $row['active'] = $row['active'] ? 'true' : 'false';
            foreach (['sku', 'name', 'unit'] as $field) {
                if (preg_match('/^\s*[=+@-]/', $row[$field])) {
                    $row[$field] = "'".$row[$field];
                }
            }
            fputcsv($output, $row, ',', '"', '');
        }

    }
}
