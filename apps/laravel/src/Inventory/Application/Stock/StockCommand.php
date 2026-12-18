<?php

namespace App\Inventory\Application\Stock;

use App\Inventory\Domain\Enum\StockOperation;
use App\Inventory\Domain\Service\InventoryFields;
use InvalidArgumentException;

final readonly class StockCommand
{
    private function __construct(
        public int $part,
        public StockOperation $type,
        public string $key,
        public ?int $amount,
        public ?int $order,
        public ?int $reservation,
    ) {}

    public static function fromInput(int $id, StockOperation $type, object $input): self
    {
        $key = InventoryFields::required($input->idempotency_key ?? null, 'idempotency_key');
        if (strlen($key) > 255) {
            throw new InvalidArgumentException('Key exceeds 255 bytes.');
        }
        $amount = $type === StockOperation::Release ? null : InventoryFields::number($input->quantity ?? null);
        $order = $type === StockOperation::Reserve ? InventoryFields::number($input->work_order_id ?? null) : null;
        $reservation = in_array($type, [StockOperation::Consume, StockOperation::Release, StockOperation::Return], true)
            ? InventoryFields::number($input->reservation_id ?? null) : null;
        if (count((array) $input) !== count(array_filter([$key, $amount, $order, $reservation], fn ($v) => $v !== null))) {
            throw new InvalidArgumentException('Unexpected stock command fields.');
        }

        return new self($id, $type, $key, $amount, $order, $reservation);
    }
}
