<?php

namespace App\Invoice\Domain;

use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use DomainException;

final class InvoiceLifecycle
{
    public static function requireUnpaid(WorkOrderStatus $status, bool $paid): void
    {
        if ($status !== WorkOrderStatus::WaitingForPayment || $paid) {
            throw new DomainException('Expected an unpaid work order awaiting payment.');
        }
    }

    public static function requireIssued(InvoiceStatus $status): void
    {
        if ($status !== InvoiceStatus::Issued) {
            throw new DomainException('Invoice already void.');
        }
    }
}
