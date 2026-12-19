<?php

use App\Inventory\Application\Stock\StockCommand;
use App\Inventory\Domain\Enum\StockOperation;
use App\Inventory\Domain\Service\StockMovementPolicy;
use PHPUnit\Framework\TestCase;

final class StockMovementPolicyTest extends TestCase
{
    public function test_command_parsing(): void
    {
        $input = (object) ['idempotency_key' => ' 0 ', 'quantity' => '2', 'work_order_id' => '3'];
        $command = StockCommand::fromInput(1, StockOperation::Reserve, $input);
        self::assertSame('0', $command->key);
        self::assertSame(2, $command->amount);
        self::assertSame(3, $command->order);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unexpected stock command fields.');
        StockCommand::fromInput(1, StockOperation::Release, (object) [
            'idempotency_key' => 'release', 'reservation_id' => 1, 'quantity' => 1,
        ]);
    }

    public function test_movement_table(): void
    {
        $balance = ['active' => true, 'available' => 3];
        $reservation = ['remaining' => 3, 'consumed' => 2];
        self::assertSame([2, 0], StockMovementPolicy::deltas(StockOperation::Receive, 2, $balance, null));
        self::assertSame([0, 2], StockMovementPolicy::deltas(StockOperation::Reserve, 2, $balance, null));
        self::assertSame([-2, -2], StockMovementPolicy::deltas(StockOperation::Consume, 2, $balance, $reservation));
        self::assertSame([0, -3], StockMovementPolicy::deltas(StockOperation::Release, null, $balance, $reservation));
        self::assertSame([2, 0], StockMovementPolicy::deltas(StockOperation::Return, 2, $balance, $reservation));
    }
}
