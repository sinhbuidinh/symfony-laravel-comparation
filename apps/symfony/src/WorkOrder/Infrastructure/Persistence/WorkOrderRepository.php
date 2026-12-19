<?php

namespace App\WorkOrder\Infrastructure\Persistence;

use App\Booking\Domain\Enum\BookingStatus;
use App\Invoice\Domain\InvoiceStatus;
use App\Notification\Domain\Enum\EventType;
use App\WorkOrder\Application\WorkOrderStore;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use App\Workshop\Infrastructure\Persistence\ProfileLookup;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;
use UnexpectedValueException;

final class WorkOrderRepository implements WorkOrderStore
{
    public function __construct(private ?PDO $db = null) {}

    private function connection(): PDO
    {
        return $this->db ??= new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
    }

    private function rows(string $sql, array $params): array
    {
        $statement = $this->connection()->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            foreach (['estimate', 'completed_items'] as $field) {
                if (isset($row[$field])) {
                    $row[$field] = json_decode($row[$field], flags: JSON_THROW_ON_ERROR);
                }
            }
        }

        return $rows;
    }

    public function get(int $id, bool $lock = false): array
    {
        return $this->rows('SELECT * FROM work_orders WHERE id = ?'.($lock ? ' FOR UPDATE' : ''), [$id])[0]
            ?? throw new UnexpectedValueException('Work order not found.');
    }

    public function history(int $id): array
    {
        return $this->rows('SELECT * FROM work_order_history WHERE work_order_id = ? ORDER BY version', [$id]);
    }

    public function search(?int $mechanic, ?int $vehicle, ?WorkOrderStatus $status, int $page, int $size): array
    {
        $sql = 'SELECT * FROM work_orders WHERE true';
        $params = [];
        if ($mechanic !== null) {
            $sql .= ' AND mechanic_id = ?';
            $params[] = $mechanic;
        }
        if ($vehicle !== null) {
            $sql .= ' AND vehicle_id = ?';
            $params[] = $vehicle;
        }
        if ($status !== null) {
            $sql .= ' AND status = ?';
            $params[] = $status->value;
        }

        return $this->rows($sql.' ORDER BY id DESC LIMIT ? OFFSET ?', [...$params, $size, ($page - 1) * $size]);
    }

    public function create(int $vehicle, ?int $booking, int $actor): array
    {
        if ($booking && ! $this->rows('SELECT id FROM bookings WHERE id = ? AND vehicle_id = ? AND status = ? FOR SHARE', [$booking, $vehicle, BookingStatus::Active->value])) {
            throw new InvalidArgumentException('Expected an active booking for this vehicle.');
        }

        return $this->rows('INSERT INTO work_orders(vehicle_id, booking_id, created_by) VALUES (?, ?, ?) RETURNING *', [$vehicle, $booking, $actor])[0];
    }

    public function activeMechanic(?int $id): void
    {
        if (! $id || ! ProfileLookup::activeMechanic($this->connection(), $id)) {
            throw new DomainException('An active mechanic is required.');
        }
    }

    public function assign(int $id, int $mechanic, int $actor): array
    {
        return $this->rows('UPDATE work_orders SET mechanic_id = ?, assigned_by = ?, version = version + 1 WHERE id = ? RETURNING *', [$mechanic, $actor, $id])[0];
    }

    public function requirePayment(int $id): void
    {
        if (! $this->rows('SELECT invoice_ref FROM work_order_paid_invoices p WHERE work_order_id = ? AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.work_order_id = p.work_order_id AND i.status = ?) FOR SHARE', [$id, InvoiceStatus::Void->value])) {
            throw new DomainException('Invoice payment required.');
        }
    }

    public function save(int $id, array $next): array
    {
        return $this->rows('UPDATE work_orders SET status = ?, findings = ?, estimate = ?, completed_items = ?, version = version + 1 WHERE id = ? RETURNING *', [
            $next['status'], $next['findings'],
            isset($next['estimate']) ? json_encode($next['estimate']) : null,
            isset($next['completed_items']) ? json_encode($next['completed_items']) : null,
            $id,
        ])[0];
    }

    public function transaction(callable $action): array
    {
        $this->connection()->beginTransaction();
        try {
            $order = $action();
            $this->connection()->commit();

            return $order;
        } catch (Throwable $e) {
            $this->connection()->rollBack();
            throw $e;
        }
    }

    public function record(array $order, ?string $old, int $actor, ?string $reason): void
    {
        $this->rows('INSERT INTO work_order_history(work_order_id, version, old_status, new_status, actor_id, reason) VALUES (?, ?, ?, ?, ?, ?)',
            [$order['id'], $order['version'], $old, $order['status'], $actor, $reason]);
        $event = match (WorkOrderStatus::from($order['status'])) {
            WorkOrderStatus::Draft => EventType::WorkOrderCreated,
            WorkOrderStatus::WaitingForApproval => EventType::WorkOrderSubmittedForApproval,
            WorkOrderStatus::Approved => EventType::WorkOrderApproved,
            WorkOrderStatus::InProgress => $old === WorkOrderStatus::Approved->value ? EventType::WorkOrderStarted : null,
            WorkOrderStatus::Completed => EventType::WorkOrderCompleted,
            default => null,
        };
        if ($event) {
            $this->rows('INSERT INTO outbox_messages(event_type, payload) VALUES (?, ?)', [
                $event->value, json_encode(['work_order_id' => $order['id'], 'version' => $order['version'], 'actor_id' => $actor]),
            ]);
        }
    }
}
