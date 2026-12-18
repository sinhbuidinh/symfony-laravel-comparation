<?php

namespace App\Inventory\Application\Contract;

interface ImportBatchRepositoryInterface
{
    public int $queries { get; }

    public function stageUpload(string $name, iterable $rows): array;

    public function progress(int $id): ?array;

    public function withOwnership(int $id, callable $work): ?array;

    public function commitChunk(int $id, bool $untilComplete): ?array;
}
