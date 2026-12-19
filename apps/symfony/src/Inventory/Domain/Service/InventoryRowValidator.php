<?php

namespace App\Inventory\Domain\Service;

final class InventoryRowValidator
{
    private const MAX_SKU_BYTES = 512;

    public function validate(array $fields, int $width): array
    {
        $fields = array_map('trim', $fields);
        if (count($fields) !== $width || in_array('', $fields, true) || strlen($fields[0]) > self::MAX_SKU_BYTES) {
            return ['error' => 'invalid_fields'];
        }
        $active = strtolower($fields[3] ?? 'true');
        if (! in_array($active, ['true', 'false', '1', '0'], true)) {
            return ['error' => 'invalid_active'];
        }

        return ['sku' => $fields[0], 'name' => $fields[1], 'unit' => $fields[2], 'active' => in_array($active, ['true', '1'], true)];
    }
}
