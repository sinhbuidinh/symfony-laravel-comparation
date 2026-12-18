<?php

namespace App;

use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class InvoiceController
{
    public function __construct(private InvoiceRepository $repository) {}

    public function detail(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->repository->get(WorkOrderWorkflow::number($id)));
    }

    public function generate(Request $request, string $id): JsonResponse
    {
        return $this->write($request, $id, false);
    }

    public function voidInvoice(Request $request, string $id): JsonResponse
    {
        return $this->write($request, $id, true);
    }

    private function write(Request $request, string $id, bool $void): JsonResponse
    {
        return $this->respond(function () use ($request, $id, $void) {
            $input = json_decode($request->getContent());
            if (! is_object($input)) {
                throw new InvalidArgumentException('Expected a JSON object.');
            }

            $input->actor_id = $request->attributes->get(Staff::REQUEST_ATTRIBUTE)['id'];

            return $this->repository->write(WorkOrderWorkflow::number($id), $input, $void);
        }, $void ? JsonResponse::HTTP_OK : JsonResponse::HTTP_CREATED);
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
            if ($e->getCode() !== SqlState::ForeignKeyViolation->value) {
                throw $e;
            }

            return ApiError::ValidationError->response('Invalid reference.');
        }
    }
}
