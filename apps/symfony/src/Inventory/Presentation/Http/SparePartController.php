<?php

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\SparePart\CreateSparePart;
use App\Inventory\Application\SparePart\UpdateSparePart;
use App\Inventory\Domain\Service\InventoryFields;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class SparePartController
{
    use InventoryHttp;

    public function __construct(private CreateSparePart $create, private UpdateSparePart $update) {}

    public function create(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->create->execute($this->input($request)), JsonResponse::HTTP_CREATED);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => $this->update->execute(InventoryFields::number($id), $this->input($request)));
    }
}
