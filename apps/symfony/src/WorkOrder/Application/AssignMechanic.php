<?php

namespace App\WorkOrder\Application;

use App\Shared\Domain\Input;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use DomainException;

final readonly class AssignMechanic
{
    public function __construct(private WorkOrderStore $store) {}

    public function execute(int $id, mixed $version, mixed $mechanicId, int $actor): array
    {
        return $this->store->transaction(function () use ($id, $version, $mechanicId, $actor) {
            $order = $this->store->get($id, true);
            WorkOrderAccess::checkVersion($order, $version);
            if ($order['mechanic_id'] || ! WorkOrderStatus::from($order['status'])->allows(WorkOrderStatus::Cancelled)) {
                throw new DomainException('Assignment unavailable.');
            }
            $mechanic = Input::number($mechanicId);
            $this->store->activeMechanic($mechanic);

            return $this->store->assign($id, $mechanic, $actor);
        });
    }
}
