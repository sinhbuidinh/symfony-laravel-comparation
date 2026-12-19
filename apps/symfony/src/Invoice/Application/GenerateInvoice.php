<?php

namespace App\Invoice\Application;

use App\Invoice\Domain\InvoiceLifecycle;
use App\Pricing\Application\CalculatePrice;
use App\Shared\Domain\Input;
use App\Shared\Domain\Money;
use App\WorkOrder\Domain\Enum\WorkOrderStatus;

final readonly class GenerateInvoice
{
    public function __construct(private InvoiceStore $store, private CalculatePrice $pricing) {}

    public function execute(int $id, int $actor, mixed $promotion): array
    {
        return $this->store->transaction(function () use ($id, $actor, $promotion) {
            $order = $this->store->lockOrder($id);
            InvoiceLifecycle::requireUnpaid(WorkOrderStatus::from($order['status']), $order['paid']);
            $code = $promotion === null ? null : Input::required($promotion, 'promotion');
            $tax = $this->taxBps();
            $price = $this->pricing->calculate(json_decode($order['estimate'], flags: JSON_THROW_ON_ERROR),
                $order['is_member'], $order['insured'], $code, $tax);
            $invoiceId = $this->store->insert($order, $actor, $code, $tax, $price);

            return $this->store->get($invoiceId);
        });
    }

    private function taxBps(): int
    {
        $rate = getenv('INVOICE_TAX_BPS');
        $tax = $rate === false ? 1000 : filter_var($rate, FILTER_VALIDATE_INT);
        if ($tax === false || $tax < 0 || $tax > Money::BASIS_POINTS) {
            throw new \RuntimeException('Invalid INVOICE_TAX_BPS.');
        }

        return $tax;
    }
}
