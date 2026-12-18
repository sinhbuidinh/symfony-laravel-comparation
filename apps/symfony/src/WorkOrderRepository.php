<?php

namespace App;

use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;
use UnexpectedValueException;

final class WorkOrderRepository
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
        $this->get($id);

        return $this->rows('SELECT * FROM work_order_history WHERE work_order_id = ? ORDER BY version', [$id]);
    }

    public function search(array $filters): array
    {
        $page = WorkOrderWorkflow::number($filters['page'] ?? 1, 2147483647);
        $size = WorkOrderWorkflow::number($filters['per_page'] ?? 20, 100);
        $sql = 'SELECT * FROM work_orders WHERE true';
        $params = [];
        if (isset($filters['vehicle_id'])) {
            $sql .= ' AND vehicle_id = ?';
            $params[] = WorkOrderWorkflow::number($filters['vehicle_id']);
        }
        if (isset($filters['status'])) {
            if (! in_array($filters['status'], array_keys(WorkOrderWorkflow::NEXT), true)) {
                throw new InvalidArgumentException('Unknown status.');
            }
            $sql .= ' AND status = ?';
            $params[] = $filters['status'];
        }

        return [
            'data' => $this->rows($sql.' ORDER BY id DESC LIMIT ? OFFSET ?', [...$params, $size, ($page - 1) * $size]),
            'page' => $page, 'per_page' => $size,
        ];
    }

    private function create(object $input, int $actor): array
    {
        $vehicle = WorkOrderWorkflow::number($input->vehicle_id ?? null);
        $booking = isset($input->booking_id) ? WorkOrderWorkflow::number($input->booking_id) : null;
        if ($booking && ! $this->rows("SELECT id FROM bookings WHERE id = ? AND vehicle_id = ? AND status = 'active' FOR SHARE", [$booking, $vehicle])) {
            throw new InvalidArgumentException('Expected an active booking for this vehicle.');
        }

        return $this->rows('INSERT INTO work_orders(vehicle_id, booking_id, created_by) VALUES (?, ?, ?) RETURNING *', [$vehicle, $booking, $actor])[0];
    }

    private function activeMechanic(?int $id): void
    {
        if (! $id || ! $this->rows('SELECT id FROM mechanics WHERE id = ? AND active FOR SHARE', [$id])) {
            throw new DomainException('An active mechanic is required.');
        }
    }

    private function update(array $order, object $input, int $actor, ?string $token, bool $assign): array
    {
        if ($order['version'] !== WorkOrderWorkflow::number($input->version ?? null)) {
            throw new DomainException('Stale version. Reload the work order.');
        }
        if ($assign) {
            if ($order['mechanic_id'] || ! in_array('CANCELLED', WorkOrderWorkflow::NEXT[$order['status']], true)) {
                throw new DomainException('Assignment unavailable.');
            }
            $mechanic = WorkOrderWorkflow::number($input->mechanic_id ?? null);
            $this->activeMechanic($mechanic);

            return $this->rows('UPDATE work_orders SET mechanic_id = ?, assigned_by = ?, version = version + 1 WHERE id = ? RETURNING *', [$mechanic, $actor, $order['id']])[0];
        }
        $next = WorkOrderWorkflow::advance($order, $input);
        switch ($next['status']) {
            case 'APPROVED':
                $permission = $this->rows('SELECT token_hash FROM work_order_approvers WHERE actor_id = ? FOR SHARE', [$actor]);
                if (! $token || ! hash_equals($permission[0]['token_hash'] ?? '', hash('sha256', $token))) {
                    throw new DomainException('Approval permission required.', 403);
                }
                break;
            case 'IN_PROGRESS':
                $this->activeMechanic($order['mechanic_id']);
                break;
            case 'COMPLETED':
                if (! $this->rows("SELECT invoice_ref FROM work_order_paid_invoices p WHERE work_order_id = ? AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.work_order_id = p.work_order_id AND i.status = 'VOID') FOR SHARE", [$order['id']])) {
                    throw new DomainException('Invoice payment required.');
                }
                break;
        }

        return $this->rows('UPDATE work_orders SET status = ?, findings = ?, estimate = ?, completed_items = ?, version = version + 1 WHERE id = ? RETURNING *', [
            $next['status'], $next['findings'],
            isset($next['estimate']) ? json_encode($next['estimate']) : null,
            isset($next['completed_items']) ? json_encode($next['completed_items']) : null,
            $order['id'],
        ])[0];
    }

    public function write(?int $id, object $input, ?string $token, bool $assign): array
    {
        $actor = WorkOrderWorkflow::number($input->actor_id ?? null);
        $reason = isset($input->reason) ? WorkOrderWorkflow::required($input->reason, 'reason') : null;
        $this->db->beginTransaction();
        try {
            $before = $id ? $this->get($id, true) : null;
            $order = $before ? $this->update($before, $input, $actor, $token, $assign) : $this->create($input, $actor);
            if (! $assign) {
                $this->record($order, $before['status'] ?? null, $actor, $reason);
            }
            $this->db->commit();

            return $order;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function record(array $order, ?string $old, int $actor, ?string $reason): void
    {
        $this->rows('INSERT INTO work_order_history(work_order_id, version, old_status, new_status, actor_id, reason) VALUES (?, ?, ?, ?, ?, ?)',
            [$order['id'], $order['version'], $old, $order['status'], $actor, $reason]);
        $event = match ($order['status']) {
            'DRAFT' => 'WorkOrderCreated',
            'WAITING_FOR_APPROVAL' => 'WorkOrderSubmittedForApproval',
            'APPROVED' => 'WorkOrderApproved',
            'IN_PROGRESS' => $old === 'APPROVED' ? 'WorkOrderStarted' : null,
            'COMPLETED' => 'WorkOrderCompleted',
            default => null,
        };
        if ($event) {
            $this->rows('INSERT INTO outbox_messages(event_type, payload) VALUES (?, ?)', [
                $event, json_encode(['work_order_id' => $order['id'], 'version' => $order['version'], 'actor_id' => $actor]),
            ]);
        }
    }
}
