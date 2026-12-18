<?php

namespace App\Inventory\Infrastructure\Persistence;

use App\Inventory\Application\Contract\StockQueryInterface;
use UnexpectedValueException;

final class StockQuery implements StockQueryInterface
{
    public function __construct(private InventoryConnection $db) {}

    public function balance(int $id): array
    {
        return $this->db->rows('SELECT b.*, b.quantity - b.reserved AS available, p.active FROM inventory_balances b
            JOIN spare_parts p ON p.id = b.spare_part_id WHERE p.id = ?', [$id])[0]
            ?? throw new UnexpectedValueException('Part not found.');
    }

    public function ledger(int $id): array
    {
        $this->balance($id);

        return $this->db->rows('SELECT * FROM inventory_transactions WHERE spare_part_id = ? ORDER BY version', [$id]);
    }
}
