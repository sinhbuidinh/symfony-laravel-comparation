<?php

namespace App\WorkOrder\Application;

use App\Shared\Input;
use App\StaffRole;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use DomainException;

final class WorkOrderAccess
{
    public static function checkVersion(array $order, mixed $version): void
    {
        if ($order['version'] !== Input::number($version)) {
            throw new DomainException('Stale version. Reload the work order.');
        }
    }

    public static function canTransition(StaffRole $role, ?WorkOrderStatus $target): bool
    {
        return match ($role) {
            StaffRole::Admin, StaffRole::Manager => true,
            StaffRole::Receptionist => $target === WorkOrderStatus::Cancelled,
            StaffRole::Mechanic => in_array($target, [
                WorkOrderStatus::Inspecting, WorkOrderStatus::WaitingForApproval,
                WorkOrderStatus::InProgress, WorkOrderStatus::OnHold,
                WorkOrderStatus::WaitingForPayment, WorkOrderStatus::Completed,
            ], true),
        };
    }
}
