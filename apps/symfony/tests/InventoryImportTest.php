<?php

use App\Inventory\Application\Contract\ImportBatchRepositoryInterface;
use App\Inventory\Application\Import\ProcessInventoryChunk;
use App\Inventory\Application\Import\RetryableImportFailure;
use App\Inventory\Domain\Service\InventoryRowValidator;
use PHPUnit\Framework\TestCase;

final class InventoryImportTest extends TestCase
{
    public function test_row_rules(): void
    {
        $validator = new InventoryRowValidator;
        self::assertSame(['error' => 'invalid_active'], $validator->validate(['A', 'belt', 'pc', 'yes'], 4));
        self::assertSame(['error' => 'invalid_fields'], $validator->validate([str_repeat('a', 513), 'belt', 'pc'], 3));
        self::assertSame(['sku' => 'a', 'name' => 'belt', 'unit' => 'pc', 'active' => false],
            $validator->validate([' a ', 'belt', 'pc', ' FALSE '], 4));
        self::assertTrue($validator->validate(['a', 'belt', 'pc'], 3)['active']);
    }

    public function test_only_continuous_processing_retries_and_stops_after_three_retries(): void
    {
        $repository = $this->createMock(ImportBatchRepositoryInterface::class);
        $repository->expects(self::exactly(2))->method('withOwnership')
            ->willReturnCallback(fn (int $id, callable $work) => $work());
        $error = new PDOException;
        $repository->expects(self::exactly(5))->method('commitChunk')
            ->willThrowException(new RetryableImportFailure(previous: $error));
        $worker = new ProcessInventoryChunk($repository);
        foreach ([0, 3] as $expected) {
            try {
                $worker->processChunk(1, $expected > 0);
                self::fail('Expected the original failure.');
            } catch (PDOException $e) {
                self::assertSame($error, $e);
                self::assertSame($expected, $worker->retries);
            }
        }
    }
}
