<?php

namespace App\Inventory\Application\Import;

use App\Inventory\Application\Contract\ImportBatchRepositoryInterface;
use App\Inventory\Domain\Enum\ImportBatchStatus;

final class ProcessInventoryChunk
{
    private const MAX_RETRIES = 3;

    private const BACKOFF_MICROSECONDS = 100000;

    public private(set) int $retries = 0;

    public function __construct(private ImportBatchRepositoryInterface $repository) {}

    public function queries(): int
    {
        return $this->repository->queries;
    }

    public function processChunk(int $id, bool $untilComplete = false): ?array
    {
        if ($id < 1) {
            return null;
        }

        $this->retries = 0;

        return $this->repository->withOwnership($id, function () use ($id, $untilComplete) {
            do {
                try {
                    $batch = $this->repository->commitChunk($id, $untilComplete);
                } catch (RetryableImportFailure $e) {
                    if (! $untilComplete || $this->retries >= self::MAX_RETRIES) {
                        throw $e->getPrevious() ?? $e;
                    }
                    usleep(self::BACKOFF_MICROSECONDS * ++$this->retries);

                    continue;
                }
                if (! $untilComplete || ! $batch || ImportBatchStatus::from($batch['status']) === ImportBatchStatus::Completed) {
                    return $batch;
                }
            } while (true);

        });
    }
}
