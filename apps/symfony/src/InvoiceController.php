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

            return $this->repository->write(WorkOrderWorkflow::number($id), $input, $void);
        }, $void ? 200 : 201);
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
            if ($e->getCode() !== '23503') {
                throw $e;
            }

            return new JsonResponse(['type' => 'validation_error', 'message' => 'Invalid reference.'], 422);
        }
    }
}
