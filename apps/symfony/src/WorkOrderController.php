<?php

namespace App;

use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class WorkOrderController
{
    public function __construct(private WorkOrderRepository $repository) {}

    public function orders(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            return $this->write($request);
        }

        return $this->respond(fn () => $this->repository->search($request->query->all()));
    }

    public function detail(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->repository->get(WorkOrderWorkflow::number($id)));
    }

    public function history(string $id): JsonResponse
    {
        return $this->respond(fn () => $this->repository->history(WorkOrderWorkflow::number($id)));
    }

    public function transition(Request $request, string $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    public function assign(Request $request, string $id): JsonResponse
    {
        return $this->write($request, $id, true);
    }

    private function write(Request $request, ?string $id = null, bool $assign = false): JsonResponse
    {
        return $this->respond(function () use ($request, $id, $assign) {
            $input = json_decode($request->getContent());
            if (! is_object($input)) {
                throw new InvalidArgumentException('Expected a JSON object.');
            }
            preg_match('/^Bearer (\S+)$/iD', $request->headers->get('Authorization', ''), $matches);

            return $this->repository->write($id === null ? null : WorkOrderWorkflow::number($id), $input, $matches[1] ?? null, $assign);
        }, $id === null ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK);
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
