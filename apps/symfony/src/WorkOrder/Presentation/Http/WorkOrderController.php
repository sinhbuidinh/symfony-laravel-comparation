<?php

namespace App\WorkOrder\Presentation\Http;

use App\Identity\Presentation\Http\StaffContext;
use App\Shared\Domain\Input;
use App\Shared\Infrastructure\SqlState;
use App\Shared\Presentation\ApiError;
use App\WorkOrder\Application\AssignMechanic;
use App\WorkOrder\Application\CreateWorkOrder;
use App\WorkOrder\Application\TransitionWorkOrder;
use App\WorkOrder\Application\WorkOrderQuery;
use DomainException;
use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final class WorkOrderController
{
    public function __construct(
        private CreateWorkOrder $create,
        private AssignMechanic $assignMechanic,
        private TransitionWorkOrder $transitionOrder,
        private WorkOrderQuery $orders,
    ) {}

    public function orders(Request $request): JsonResponse
    {
        if ($request->isMethod(Request::METHOD_POST)) {
            return $this->write($request);
        }

        return $this->respond(fn () => $this->orders->search($request->query->all(), $request->attributes->get(StaffContext::REQUEST_ATTRIBUTE)['mechanic_id']));
    }

    public function detail(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => $this->orders->detail(Input::number($id), $request->attributes->get(StaffContext::REQUEST_ATTRIBUTE)['mechanic_id']));
    }

    public function history(Request $request, string $id): JsonResponse
    {
        return $this->respond(fn () => $this->orders->history(Input::number($id), $request->attributes->get(StaffContext::REQUEST_ATTRIBUTE)['mechanic_id']));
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
            $actor = $request->attributes->get(StaffContext::REQUEST_ATTRIBUTE);
            $reason = isset($input->reason) ? Input::required($input->reason, 'reason') : null;
            if ($id === null) {
                return $this->create->execute($input, $actor['id'], $reason);
            }
            $orderId = Input::number($id);
            $version = $input->version ?? null;

            return $assign
                ? $this->assignMechanic->execute($orderId, $version, $input->mechanic_id ?? null, $actor['id'])
                : $this->transitionOrder->execute($orderId, $version, $input, $actor, $reason);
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
