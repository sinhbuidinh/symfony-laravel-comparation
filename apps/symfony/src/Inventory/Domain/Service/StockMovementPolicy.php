<?php

namespace App\Inventory\Domain\Service;

use App\Inventory\Domain\Enum\StockOperation;
use DomainException;

final class StockMovementPolicy
{
    public static function deltas(StockOperation $type, ?int $amount, array $balance, ?array $reservation): array
    {
        if ($reservation !== null) {
            $amount ??= $reservation['remaining'];
            if (! $amount || $amount > $reservation[$type === StockOperation::Return ? 'consumed' : 'remaining']) {
                throw new DomainException('Insufficient reserved or consumed units.');
            }
        }
        if ($type === StockOperation::Reserve && (! $balance['active'] || $balance['available'] < $amount)) {
            throw new DomainException('Part unavailable.');
        }

        return match ($type) {
            StockOperation::Receive, StockOperation::Return => [$amount, 0],
            StockOperation::Reserve => [0, $amount],
            StockOperation::Consume => [-$amount, -$amount],
            StockOperation::Release => [0, -$amount],
        };
    }
}
