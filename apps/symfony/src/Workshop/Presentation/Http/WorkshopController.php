<?php

namespace App\Workshop\Presentation\Http;

use App\Shared\Presentation\ApiError;
use App\Workshop\Application\ProfileCommands;
use App\Workshop\Application\ProfileConflict;
use App\Workshop\Application\WorkshopRepositoryInterface;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class WorkshopController
{
    public function __construct(private WorkshopRepositoryInterface $profiles, private ProfileCommands $commands) {}

    public function customers(Request $request): JsonResponse
    {
        return $this->respond($request, function () use ($request) {
            if ($request->isMethod(Request::METHOD_POST)) {
                return $this->commands->createCustomer(ProfileInput::body($request->getContent()));
            }

            return $this->profiles->search(...ProfileInput::pagination($request->query->all()));
        });
    }

    public function customer(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, fn (int $key) => $request->isMethod(Request::METHOD_PATCH)
            ? $this->commands->updateCustomer($key, ProfileInput::body($request->getContent()))
            : $this->profiles->customer($key), $id);
    }

    public function vehicles(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, function (int $owner) use ($request) {
            if (! $this->profiles->customer($owner)) {
                return null;
            }
            if ($request->isMethod(Request::METHOD_POST)) {
                return $this->commands->addVehicle($owner, ProfileInput::body($request->getContent()));
            }
            [, $page, $size] = ProfileInput::pagination($request->query->all());

            return $this->profiles->vehicles($owner, $page, $size);
        }, $id);
    }

    public function vehicle(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, fn (int $key) => $request->isMethod(Request::METHOD_PATCH)
            ? $this->commands->updateVehicle($key, ProfileInput::body($request->getContent()))
            : $this->profiles->vehicle($key), $id);
    }

    private function respond(Request $request, callable $action, ?string $id = null): JsonResponse
    {
        $key = $id === null ? null : filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        try {
            $row = $key === false ? null : $action($key);

            return $row === null ? ApiError::NotFound->response('Resource not found.') : new JsonResponse($row, $request->isMethod(Request::METHOD_POST) ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK);
        } catch (InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        } catch (ProfileConflict $e) {
            return ApiError::Conflict->response($e->getMessage());
        }
    }
}
