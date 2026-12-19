<?php

namespace App\Invoice\Application;

use App\Invoice\Domain\InvoiceLifecycle;
use App\Invoice\Domain\InvoiceStatus;
use App\Shared\Domain\Input;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;

final readonly class VoidInvoice
{
    public function __construct(private InvoiceStore $store) {}

    public function execute(int $id, int $actor, mixed $reason): array
    {
        return $this->store->transaction(function () use ($id, $actor, $reason) {
            $invoice = $this->store->get($id);
            $order = $this->store->lockOrder($invoice['work_order_id']);
            InvoiceLifecycle::requireUnpaid(WorkOrderStatus::from($order['status']), $order['paid']);
            $reason = Input::required($reason, 'reason');
            InvoiceLifecycle::requireIssued(InvoiceStatus::from($invoice['status']));
            $this->store->markVoid($id, $actor, $reason);

            return $this->store->get($id);
        });
    }
}
