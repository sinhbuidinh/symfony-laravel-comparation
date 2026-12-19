<?php

namespace App\WorkOrder\Domain\Enum;

enum WorkOrderStatus: string
{
    case Draft = 'DRAFT';
    case Inspecting = 'INSPECTING';
    case WaitingForApproval = 'WAITING_FOR_APPROVAL';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Cancelled = 'CANCELLED';
    case InProgress = 'IN_PROGRESS';
    case OnHold = 'ON_HOLD';
    case WaitingForPayment = 'WAITING_FOR_PAYMENT';
    case Completed = 'COMPLETED';

    public function allows(self $target): bool
    {
        $next = match ($this) {
            self::Draft => [self::Inspecting, self::Cancelled],
            self::Inspecting => [self::WaitingForApproval, self::Cancelled],
            self::WaitingForApproval => [self::Approved, self::Rejected, self::Cancelled],
            self::Approved => [self::InProgress, self::Cancelled],
            self::InProgress => [self::OnHold, self::WaitingForPayment],
            self::OnHold => [self::InProgress],
            self::WaitingForPayment => [self::Completed],
            self::Completed, self::Cancelled, self::Rejected => [],
        };

        return in_array($target, $next, true);
    }
}
