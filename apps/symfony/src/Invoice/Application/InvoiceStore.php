<?php

namespace App\Invoice\Application;

interface InvoiceStore
{
    public function get(int $id): array;

    public function transaction(callable $operation): array;

    public function lockOrder(int $orderId): array;

    public function insert(array $order, int $actor, ?string $promotion, int $tax, array $price): int;

    public function markVoid(int $id, int $actor, string $reason): void;
}
