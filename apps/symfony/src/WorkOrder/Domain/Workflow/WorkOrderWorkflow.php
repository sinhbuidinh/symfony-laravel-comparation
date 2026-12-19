<?php

namespace App\WorkOrder\Domain\Workflow;

use App\Shared\Domain\Input;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use DomainException;

final class WorkOrderWorkflow
{
    public static function advance(array $order, object $input): array
    {
        $target = WorkOrderStatus::tryFrom(Input::required($input->status ?? null, 'status'));
        if (! $target || ! WorkOrderStatus::from($order['status'])->allows($target)) {
            throw new DomainException('Transition forbidden from current status.');
        }
        switch ($target) {
            case WorkOrderStatus::Inspecting:
                $order['findings'] = Input::required($input->findings ?? null, 'findings');
                break;
            case WorkOrderStatus::WaitingForApproval:
                Input::required($order['findings'], 'findings');
                $order['estimate'] = RepairItems::estimate($input->estimate ?? null);
                break;
            case WorkOrderStatus::Approved:
                RepairItems::estimate($order['estimate']);
                break;
            case WorkOrderStatus::WaitingForPayment:
                $order['completed_items'] = RepairItems::completed($input->completed_items ?? null, $order['estimate']);
                break;
            case WorkOrderStatus::OnHold:
            case WorkOrderStatus::Cancelled:
            case WorkOrderStatus::Rejected:
                Input::required($input->reason ?? null, 'reason');
                break;
        }
        $order['status'] = $target->value;

        return $order;
    }
}
