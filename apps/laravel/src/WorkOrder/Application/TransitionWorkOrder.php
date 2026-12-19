<?php

namespace App\WorkOrder\Application;

use App\Identity\Domain\Enum\StaffRole;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use App\WorkOrder\Domain\Workflow\WorkOrderWorkflow;
use DomainException;

final readonly class TransitionWorkOrder
{
    public function __construct(private WorkOrderStore $store) {}

    public function execute(int $id, mixed $version, object $input, array $actor, ?string $reason): array
    {
        return $this->store->transaction(function () use ($id, $version, $input, $actor, $reason) {
            $order = $this->store->get($id, true);
            WorkOrderAccess::checkVersion($order, $version);
            $role = StaffRole::from($actor['role']);
            $target = is_string($input->status ?? null) ? WorkOrderStatus::tryFrom(trim($input->status)) : null;
            if (! WorkOrderAccess::canTransition($role, $target)
                || ($role === StaffRole::Mechanic && (! $actor['mechanic_id'] || $order['mechanic_id'] !== $actor['mechanic_id']))) {
                throw new DomainException('Forbidden.', 403);
            }
            $next = WorkOrderWorkflow::advance($order, $input);
            if ($target === WorkOrderStatus::InProgress) {
                $this->store->activeMechanic($order['mechanic_id']);
            }
            if ($target === WorkOrderStatus::Completed) {
                $this->store->requirePayment($id);
            }
            $saved = $this->store->save($id, $next);
            $this->store->record($saved, $order['status'], $actor['id'], $reason);

            return $saved;
        });
    }
}
