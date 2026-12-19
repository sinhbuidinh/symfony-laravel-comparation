<?php

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Contract\StockQueryInterface;
use App\Inventory\Application\Stock\ChangeStock;
use App\Inventory\Application\Stock\StockCommand;
use App\Inventory\Domain\Enum\StockOperation;
use App\Inventory\Domain\Service\InventoryFields;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class StockController
{
    use InventoryHttp;

    public function __construct(private ChangeStock $change, private StockQueryInterface $query) {}

    public function balance(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->query->balance(InventoryFields::number($id)));
    }

    public function ledger(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->query->ledger(InventoryFields::number($id)));
    }

    public function stock(Request $request, string $id, string $operation): JsonResponse
    {
        return $this->respond(fn () => $this->change->execute(StockCommand::fromInput(InventoryFields::number($id), StockOperation::from($operation), $this->input($request))));
    }
}
