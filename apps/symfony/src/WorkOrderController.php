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
        if ($request->isMethod(Request::METHOD_POST)) {
            return $this->write($request);
        }

        return $this->respond(fn () => $this->repository->search($request->query->all(), $request->attributes->get(Staff::REQUEST_ATTRIBUTE)['mechanic_id']));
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
            $actor = $request->attributes->get(Staff::REQUEST_ATTRIBUTE)['id'];

            return $this->repository->write($id === null ? null : WorkOrderWorkflow::number($id), $input, $actor, $assign);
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
