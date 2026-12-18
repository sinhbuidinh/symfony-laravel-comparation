<?php

namespace App\Inventory\Infrastructure\Persistence;

use App\Inventory\Application\Contract\StockRepositoryInterface;
use App\Inventory\Application\Stock\StockCommand;
use UnexpectedValueException;

final class StockRepository implements StockRepositoryInterface
{
    public function __construct(private InventoryConnection $db) {}

    public function transaction(callable $action): array
    {
        return $this->db->transaction($action);
    }

    public function replay(string $key): ?array
    {
        // Serialize retries even when a key is reused for a different part.
        $this->db->rows('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);

        return $this->db->rows('SELECT * FROM inventory_transactions WHERE idempotency_key = ?', [$key])[0] ?? null;
    }

    public function lockBalance(int $id): array
    {
        return $this->db->rows('SELECT b.*, b.quantity - b.reserved AS available, p.active FROM inventory_balances b
            JOIN spare_parts p ON p.id = b.spare_part_id WHERE p.id = ? FOR UPDATE OF b FOR SHARE OF p', [$id])[0]
            ?? throw new UnexpectedValueException('Part not found.');
    }

    public function lockReservation(int $id, int $reservation): array
    {
        return $this->db->rows('SELECT * FROM inventory_reservations WHERE id = ? AND spare_part_id = ? FOR UPDATE', [$reservation, $id])[0]
            ?? throw new UnexpectedValueException('Reservation not found.');
    }

    public function reserve(int $id, int $order, int $amount): int
    {
        return $this->db->rows('INSERT INTO inventory_reservations (spare_part_id, work_order_id, remaining)
            VALUES (?, ?, ?) RETURNING id', [$id, $order, $amount])[0]['id'];
    }

    public function adjustReservation(int $reservation, int $delta, int $held): void
    {
        $this->db->rows('UPDATE inventory_reservations SET remaining = remaining + ?, consumed = consumed - ? WHERE id = ?',
            [$held, $delta, $reservation]);
    }

    public function record(StockCommand $command, ?int $order, ?int $reservation, int $delta, int $held): array
    {
        $id = $command->part;
        $after = $this->db->rows('UPDATE inventory_balances SET quantity = quantity + ?, reserved = reserved + ?, version = version + 1
            WHERE spare_part_id = ? RETURNING *', [$delta, $held, $id])[0];

        return $this->db->rows('INSERT INTO inventory_transactions (spare_part_id, work_order_id, reservation_id, type,
            quantity_delta, reserved_delta, quantity_after, reserved_after, version, idempotency_key)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING *',
            [$id, $order, $reservation, $command->type->value, $delta, $held, $after['quantity'], $after['reserved'], $after['version'], $command->key])[0];
    }
}
