<?php

namespace App\Inventory\Application\Contract;

interface SparePartRepositoryInterface
{
    public function create(array $fields): array;

    public function update(int $id, array $fields): array;
}
