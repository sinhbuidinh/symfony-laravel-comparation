<?php

namespace App\Inventory\Application\SparePart;

use App\Inventory\Application\Contract\SparePartRepositoryInterface;
use App\Inventory\Domain\Service\SparePartFields;

final class UpdateSparePart
{
    public function __construct(private SparePartRepositoryInterface $parts) {}

    public function execute(int $id, object $input): array
    {
        return $this->parts->update($id, SparePartFields::validate($input, false));
    }
}
