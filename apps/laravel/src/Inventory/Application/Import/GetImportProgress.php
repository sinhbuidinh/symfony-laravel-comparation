<?php

namespace App\Inventory\Application\Import;

use App\Inventory\Application\Contract\ImportBatchRepositoryInterface;

final class GetImportProgress
{
    public function __construct(private ImportBatchRepositoryInterface $repository) {}

    public function progress(int $id): ?array
    {
        return $this->repository->progress($id);
    }
}
