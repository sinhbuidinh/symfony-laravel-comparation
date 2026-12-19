<?php

use App\Invoice\Domain\InvoiceLifecycle;
use App\Invoice\Domain\InvoiceStatus;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;
use PHPUnit\Framework\TestCase;

final class InvoiceLifecycleTest extends TestCase
{
    public function test_paid_order_is_ineligible(): void
    {
        $this->expectException(DomainException::class);
        InvoiceLifecycle::requireUnpaid(WorkOrderStatus::WaitingForPayment, true);
    }

    public function test_void_is_final(): void
    {
        $this->expectException(DomainException::class);
        InvoiceLifecycle::requireIssued(InvoiceStatus::Void);
    }
}
