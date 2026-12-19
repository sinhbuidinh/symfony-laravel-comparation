<?php

namespace App\Inventory\Domain\Service;

use InvalidArgumentException;

final class SparePartFields
{
    public static function validate(object $input, bool $creating): array
    {
        $fields = [];
        foreach (['sku', 'name', 'unit'] as $field) {
            if ($creating || property_exists($input, $field)) {
                $fields[$field] = InventoryFields::required($input->$field ?? null, $field);
            }
        }
        if (property_exists($input, 'active')) {
            if (! is_bool($input->active)) {
                throw new InvalidArgumentException('Expected boolean active.');
            }
            $fields['active'] = $input->active;
        }
        if (! $fields || count($fields) !== count((array) $input)) {
            throw new InvalidArgumentException('Expected spare part fields only.');
        }

        return $fields;
    }
}
