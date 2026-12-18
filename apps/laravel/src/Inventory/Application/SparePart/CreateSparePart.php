<?php

namespace App\Inventory\Application\SparePart;

use App\Inventory\Application\Contract\SparePartRepositoryInterface;
use App\Inventory\Domain\Service\SparePartFields;

final class CreateSparePart
{
    public function __construct(private SparePartRepositoryInterface $parts) {}

    public function execute(object $input): array
    {
        return $this->parts->create(SparePartFields::validate($input, true));
    }
}
