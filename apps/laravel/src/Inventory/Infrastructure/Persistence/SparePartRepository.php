<?php

namespace App\Inventory\Infrastructure\Persistence;

use App\Inventory\Application\Contract\SparePartRepositoryInterface;
use UnexpectedValueException;

final class SparePartRepository implements SparePartRepositoryInterface
{
    public function __construct(private InventoryConnection $db) {}

    public function create(array $fields): array
    {
        return $this->db->transaction(function () use ($fields) {
            $part = $this->db->rows('INSERT INTO spare_parts (sku, name, unit, active) VALUES (?, ?, ?, ?) RETURNING *',
                [$fields['sku'], $fields['name'], $fields['unit'], ($fields['active'] ?? true) ? 'true' : 'false'])[0];
            $this->db->rows('INSERT INTO inventory_balances (spare_part_id) VALUES (?)', [$part['id']]);

            return $part;
        });
    }

    public function update(int $id, array $fields): array
    {
        if (isset($fields['active'])) {
            $fields['active'] = $fields['active'] ? 'true' : 'false';
        }
        $sets = implode(', ', array_map(fn ($key) => "$key = ?", array_keys($fields)));

        return $this->db->rows("UPDATE spare_parts SET $sets WHERE id = ? RETURNING *", [...array_values($fields), $id])[0]
            ?? throw new UnexpectedValueException('Part not found.');
    }
}
