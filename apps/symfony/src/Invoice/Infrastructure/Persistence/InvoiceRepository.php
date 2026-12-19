<?php

namespace App\Invoice\Infrastructure\Persistence;

use App\Invoice\Application\InvoiceStore;
use App\Invoice\Domain\InvoiceStatus;
use DomainException;
use PDO;
use Throwable;
use UnexpectedValueException;

final class InvoiceRepository implements InvoiceStore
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

    public function get(int $id): array
    {
        $invoice = $this->rows('SELECT * FROM invoices WHERE id = ?', [$id])[0]
            ?? throw new UnexpectedValueException('Invoice not found.');
        $invoice['discounts'] = json_decode($invoice['discounts'], true, flags: JSON_THROW_ON_ERROR);
        $invoice['lines'] = $this->rows('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$id]);

        return $invoice;
    }

    public function transaction(callable $operation): array
    {
        $this->db->beginTransaction();
        try {
            $invoice = $operation();
            $this->db->commit();

            return $invoice;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function lockOrder(int $orderId): array
    {
        $order = $this->rows('SELECT w.*, v.customer_id, c.is_member FROM work_orders w
            JOIN vehicles v ON v.id = w.vehicle_id JOIN customers c ON c.id = v.customer_id
            WHERE w.id = ? FOR UPDATE OF w FOR SHARE OF v, c', [$orderId])[0]
            ?? throw new UnexpectedValueException('Work order not found.');
        $order['paid'] = (bool) $this->rows('SELECT 1 FROM work_order_paid_invoices WHERE work_order_id = ?', [$orderId]);

        return $order;
    }

    public function markVoid(int $id, int $actor, string $reason): void
    {
        if (! $this->rows('UPDATE invoices SET status = ?, void_reason = ?, voided_by = ?, voided_at = clock_timestamp()
            WHERE id = ? AND status = ? RETURNING id', [InvoiceStatus::Void->value, $reason, $actor, $id, InvoiceStatus::Issued->value])) {
            throw new DomainException('Invoice already void.');
        }
    }

    public function insert(array $order, int $actor, ?string $promotion, int $tax, array $price): int
    {
        $id = $this->rows('INSERT INTO invoices (work_order_id, customer_id, issued_by, promotion, labor_cents, parts_cents,
            subtotal_cents, discount_cents, discounts, tax_bps, tax_cents, total_cents)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (work_order_id) DO NOTHING RETURNING id', [
            $order['id'], $order['customer_id'], $actor, $promotion, $price['labor_cents'], $price['parts_cents'],
            $price['subtotal_cents'], $price['discount_cents'], json_encode($price['discounts']), $tax, $price['tax_cents'], $price['total_cents'],
        ])[0]['id'] ?? throw new DomainException('Invoice already exists.');
        $insert = $this->db->prepare('INSERT INTO invoice_items (invoice_id, kind, description, quantity, unit_price_cents, line_total_cents) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($price['lines'] as $line) {
            $insert->execute([$id, ...$line]);
        }

        return $id;
    }
}
