<?php

namespace App\Invoice\Application;

final readonly class GetInvoice
{
    public function __construct(private InvoiceStore $store) {}

    public function execute(int $id): array
    {
        return $this->store->get($id);
    }
}
