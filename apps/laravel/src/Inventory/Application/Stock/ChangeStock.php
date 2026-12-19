<?php

namespace App\Inventory\Application\Stock;

use App\Inventory\Application\Contract\StockRepositoryInterface;
use App\Inventory\Domain\Enum\StockOperation;
use App\Inventory\Domain\Service\StockMovementPolicy;
use DomainException;

final class ChangeStock
{
    public function __construct(private StockRepositoryInterface $stock) {}

    public function execute(StockCommand $command): array
    {
        return $this->stock->transaction(function () use ($command) {
            $id = $command->part;
            $type = $command->type;
            $order = $command->order;
            $reservation = $command->reservation;
            $amount = $command->amount;
            $previous = $this->stock->replay($command->key);
            if ($previous) {
                if ($previous['spare_part_id'] !== $id || $previous['type'] !== $type->value
                    || ($order && $previous['work_order_id'] !== $order)
                    || ($reservation && $previous['reservation_id'] !== $reservation)
                    || ($amount && abs($previous[$type === StockOperation::Reserve ? 'reserved_delta' : 'quantity_delta']) !== $amount)) {
                    throw new DomainException('Idempotency key already used for another command.');
                }

                return $previous;
            }

            $balance = $this->stock->lockBalance($id);
            $row = $reservation ? $this->stock->lockReservation($id, $reservation) : null;
            [$delta, $held] = StockMovementPolicy::deltas($type, $amount, $balance, $row);
            if ($type === StockOperation::Reserve) {
                $reservation = $this->stock->reserve($id, $order, $held);
            } elseif ($reservation) {
                $order = $row['work_order_id'];
                $this->stock->adjustReservation($reservation, $delta, $held);
            }

            return $this->stock->record($command, $order, $reservation, $delta, $held);
        });
    }
}
