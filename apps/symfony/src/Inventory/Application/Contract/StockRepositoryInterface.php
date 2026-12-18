<?php

namespace App\Inventory\Application\Contract;

use App\Inventory\Application\Stock\StockCommand;

interface StockRepositoryInterface
{
    public function transaction(callable $action): array;

    public function replay(string $key): ?array;

    public function lockBalance(int $id): array;

    public function lockReservation(int $id, int $reservation): array;

    public function reserve(int $id, int $order, int $amount): int;

    public function adjustReservation(int $reservation, int $delta, int $held): void;

    public function record(StockCommand $command, ?int $order, ?int $reservation, int $delta, int $held): array;
}
