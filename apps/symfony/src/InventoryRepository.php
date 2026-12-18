<?php

namespace App;

use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;
use UnexpectedValueException;

final class InventoryRepository
{
    private PDO $db;

    public function __construct()
    {
        $this->db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
    }

    private function rows(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    private function transaction(callable $action): array
    {
        $this->db->beginTransaction();
        try {
            $result = $action();
            $this->db->commit();

            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function save(?int $id, object $input): array
    {
        $fields = [];
        foreach (['sku', 'name', 'unit'] as $field) {
            if ($id === null || property_exists($input, $field)) {
                $fields[$field] = WorkOrderWorkflow::required($input->$field ?? null, $field);
            }
        }
        if (property_exists($input, 'active')) {
            if (! is_bool($input->active)) {
                throw new InvalidArgumentException('Expected boolean active.');
            }
            $fields['active'] = $input->active ? 'true' : 'false';
        }
        if (! $fields || count($fields) !== count((array) $input)) {
            throw new InvalidArgumentException('Expected spare part fields only.');
        }

        return $this->transaction(function () use ($id, $fields) {
            if ($id !== null) {
                $sets = implode(', ', array_map(fn ($key) => "$key = ?", array_keys($fields)));

                return $this->rows("UPDATE spare_parts SET $sets WHERE id = ? RETURNING *", [...array_values($fields), $id])[0]
                    ?? throw new UnexpectedValueException('Part not found.');
            }
            $part = $this->rows('INSERT INTO spare_parts (sku, name, unit, active) VALUES (?, ?, ?, ?) RETURNING *',
                [$fields['sku'], $fields['name'], $fields['unit'], $fields['active'] ?? 'true'])[0];
            $this->rows('INSERT INTO inventory_balances (spare_part_id) VALUES (?)', [$part['id']]);

            return $part;
        });
    }

    public function balance(int $id, bool $lock = false): array
    {
        return $this->rows('SELECT b.*, b.quantity - b.reserved AS available, p.active FROM inventory_balances b
            JOIN spare_parts p ON p.id = b.spare_part_id WHERE p.id = ?'.($lock ? ' FOR UPDATE OF b FOR SHARE OF p' : ''), [$id])[0]
            ?? throw new UnexpectedValueException('Part not found.');
    }

    public function ledger(int $id): array
    {
        $this->balance($id);

        return $this->rows('SELECT * FROM inventory_transactions WHERE spare_part_id = ? ORDER BY version', [$id]);
    }

    public function stock(int $id, string $type, object $input): array
    {
        $key = WorkOrderWorkflow::required($input->idempotency_key ?? null, 'idempotency_key');
        if (strlen($key) > 255) {
            throw new InvalidArgumentException('Key exceeds 255 bytes.');
        }
        $amount = $type === 'release' ? null : WorkOrderWorkflow::number($input->quantity ?? null);
        $order = $type === 'reserve' ? WorkOrderWorkflow::number($input->work_order_id ?? null) : null;
        $reservation = in_array($type, ['consume', 'release', 'return'], true)
            ? WorkOrderWorkflow::number($input->reservation_id ?? null) : null;
        if (count((array) $input) !== count(array_filter([$key, $amount, $order, $reservation], fn ($v) => $v !== null))) {
            throw new InvalidArgumentException('Unexpected stock command fields.');
        }

        return $this->transaction(function () use ($id, $type, $key, $amount, $order, $reservation) {
            // Serialize retries even when a key is reused for a different part.
            $this->rows('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
            $previous = $this->rows('SELECT * FROM inventory_transactions WHERE idempotency_key = ?', [$key])[0] ?? null;
            if ($previous) {
                if ($previous['spare_part_id'] !== $id || $previous['type'] !== $type
                    || ($order && $previous['work_order_id'] !== $order)
                    || ($reservation && $previous['reservation_id'] !== $reservation)
                    || ($amount && abs($previous[$type === 'reserve' ? 'reserved_delta' : 'quantity_delta']) !== $amount)) {
                    throw new DomainException('Idempotency key already used for another command.');
                }

                return $previous;
            }

            $balance = $this->balance($id, true);
            if ($reservation) {
                $row = $this->rows('SELECT * FROM inventory_reservations WHERE id = ? AND spare_part_id = ? FOR UPDATE', [$reservation, $id])[0]
                    ?? throw new UnexpectedValueException('Reservation not found.');
                $order = $row['work_order_id'];
                $amount ??= $row['remaining'];
                if (! $amount || $amount > $row[$type === 'return' ? 'consumed' : 'remaining']) {
                    throw new DomainException('Insufficient reserved or consumed units.');
                }
            }
            if ($type === 'reserve') {
                if (! $balance['active'] || $balance['available'] < $amount) {
                    throw new DomainException('Part unavailable.');
                }
                $reservation = $this->rows('INSERT INTO inventory_reservations (spare_part_id, work_order_id, remaining)
                    VALUES (?, ?, ?) RETURNING id', [$id, $order, $amount])[0]['id'];
            }

            [$delta, $held] = match ($type) {
                'receive', 'return' => [$amount, 0],
                'reserve' => [0, $amount],
                'consume' => [-$amount, -$amount],
                'release' => [0, -$amount],
                default => throw new UnexpectedValueException('Unknown command.'),
            };
            if ($reservation && $type !== 'reserve') {
                $this->rows('UPDATE inventory_reservations SET remaining = remaining + ?, consumed = consumed - ? WHERE id = ?',
                    [$held, $delta, $reservation]);
            }
            $after = $this->rows('UPDATE inventory_balances SET quantity = quantity + ?, reserved = reserved + ?, version = version + 1
                WHERE spare_part_id = ? RETURNING *', [$delta, $held, $id])[0];

            return $this->rows('INSERT INTO inventory_transactions (spare_part_id, work_order_id, reservation_id, type,
                quantity_delta, reserved_delta, quantity_after, reserved_after, version, idempotency_key)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING *',
                [$id, $order, $reservation, $type, $delta, $held, $after['quantity'], $after['reserved'], $after['version'], $key])[0];
        });
    }
}
