<?php

namespace App;

use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class InventoryController
{
    public function __construct(private InventoryRepository $repository) {}

    private function input(Request $request): object
    {
        $input = json_decode($request->getContent());
        if (! is_object($input)) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }

        return $input;
    }

    public function create(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->repository->save(null, $this->input($request)), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => $this->repository->save(WorkOrderWorkflow::number($id), $this->input($request)));
    }

    public function balance(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->repository->balance(WorkOrderWorkflow::number($id)));
    }

    public function ledger(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->repository->ledger(WorkOrderWorkflow::number($id)));
    }

    public function stock(Request $request, string $id, string $operation): JsonResponse
    {
        return $this->respond(fn () => $this->repository->stock(WorkOrderWorkflow::number($id), $operation, $this->input($request)));
    }

    private function respond(callable $action, int $status = 200): JsonResponse
    {
        try {
            return new JsonResponse($action(), $status);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['type' => 'validation_error', 'message' => $e->getMessage()], 422);
        } catch (UnexpectedValueException $e) {
            return new JsonResponse(['type' => 'not_found', 'message' => $e->getMessage()], 404);
        } catch (DomainException $e) {
            $denied = $e->getCode() === 403;

            return new JsonResponse(['type' => $denied ? 'forbidden' : 'conflict', 'message' => $e->getMessage()], $denied ? 403 : 409);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                return new JsonResponse(['type' => 'conflict', 'message' => 'Duplicate SKU.'], 409);
            }
            if ($e->getCode() === '22003') {
                return new JsonResponse(['type' => 'validation_error', 'message' => 'Quantity out of range.'], 422);
            }
            if ($e->getCode() !== '23503') {
                throw $e;
            }

            return new JsonResponse(['type' => 'validation_error', 'message' => 'Invalid reference.'], 422);
        }
    }
}
