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
        return $this->respond(fn () => $this->repository->save(null, $this->input($request)), JsonResponse::HTTP_CREATED);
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
        return $this->respond(fn () => $this->repository->stock(WorkOrderWorkflow::number($id), StockOperation::from($operation), $this->input($request)));
    }

    private function respond(callable $action, int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        try {
            return new JsonResponse($action(), $status);
        } catch (InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        } catch (UnexpectedValueException $e) {
            return ApiError::NotFound->response($e->getMessage());
        } catch (DomainException $e) {
            $denied = $e->getCode() === JsonResponse::HTTP_FORBIDDEN;

            return ($denied ? ApiError::Forbidden : ApiError::Conflict)->response($e->getMessage());
        } catch (PDOException $e) {
            if ($e->getCode() === SqlState::UniqueViolation->value) {
                return ApiError::Conflict->response('Duplicate SKU.');
            }
            if ($e->getCode() === SqlState::NumericOverflow->value) {
                return ApiError::ValidationError->response('Quantity out of range.');
            }
            if ($e->getCode() !== SqlState::ForeignKeyViolation->value) {
                throw $e;
            }

            return ApiError::ValidationError->response('Invalid reference.');
        }
    }
}
