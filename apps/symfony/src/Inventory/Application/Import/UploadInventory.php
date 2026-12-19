<?php

namespace App\Inventory\Application\Import;

use App\Inventory\Application\Contract\ImportBatchRepositoryInterface;
use App\Inventory\Application\Contract\InventoryReader;

final class UploadInventory
{
    public function __construct(private InventoryReader $reader, private ImportBatchRepositoryInterface $repository) {}

    public function upload(string $path, string $name): array
    {
        return $this->repository->stageUpload($name, $this->reader->rows($path));
    }
}
