<?php

namespace App;

use InvalidArgumentException;
use PDOException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class WorkshopController
{
    public function __construct(private WorkshopRepository $repository) {}

    public function customers(Request $request): JsonResponse
    {
        return $this->handle($request, false);
    }

    public function customer(Request $request, string $id): JsonResponse
    {
        return $this->handle($request, false, $id);
    }

    public function vehicles(Request $request, string $id): JsonResponse
    {
        return $this->handle($request, true, null, $id);
    }

    public function vehicle(Request $request, string $id): JsonResponse
    {
        return $this->handle($request, true, $id);
    }

    private function missing(): JsonResponse
    {
        return new JsonResponse(['type' => 'not_found', 'message' => 'Resource not found.'], 404);
    }

    private function handle(Request $request, bool $vehicle, ?string $id = null, ?string $owner = null): JsonResponse
    {
        foreach ([$owner, $id] as $key) {
            if ($key !== null && ! filter_var($key, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                return $this->missing();
            }
        }
        $ownerId = $owner === null ? null : (int) $owner;
        $recordId = $id === null ? null : (int) $id;
        if ($ownerId !== null && ! $this->repository->find(false, $ownerId)) {
            return $this->missing();
        }
        try {
            if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
                if ($recordId === null) {
                    $query = $request->query->all();
                    $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
                    $size = filter_var($query['per_page'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
                    $q = $query['q'] ?? '';
                    if (! $page || ! $size || ! is_string($q) || str_contains($q, "\0") || ! mb_check_encoding($q, 'UTF-8')) {
                        throw new InvalidArgumentException('Invalid query parameters.');
                    }

                    return new JsonResponse($this->repository->page($ownerId, trim($q), $page, $size));
                }
                $row = $this->repository->find($vehicle, $recordId);
            } else {
                $body = json_decode($request->getContent());
                if (! is_object($body)) {
                    throw new InvalidArgumentException('Expected a JSON object.');
                }
                $row = $this->repository->save($vehicle, $recordId, $ownerId, (array) $body);
            }

            return $row === null ? $this->missing() : new JsonResponse($row, $request->isMethod('POST') ? 201 : 200);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['type' => 'validation_error', 'message' => $e->getMessage()], 422);
        } catch (PDOException $e) {
            return match ($e->getCode()) {
                '23505' => new JsonResponse(['type' => 'conflict', 'message' => $vehicle ? 'Plate already registered.' : 'Email already registered.'], 409),
                '23503' => $this->missing(),
                default => throw $e,
            };
        }
    }
}
