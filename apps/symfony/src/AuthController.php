<?php

namespace App;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class AuthController
{
    public function __construct(private Accounts $accounts) {}

    public function login(Request $request): JsonResponse
    {
        $result = $this->accounts->login((array) json_decode($request->getContent(), true));

        return new JsonResponse($result ?? ['type' => ApiError::Unauthenticated->value], $result ? JsonResponse::HTTP_OK : JsonResponse::HTTP_UNAUTHORIZED, ['Cache-Control' => 'no-store']);
    }

    public function register(Request $request): JsonResponse
    {
        try {
            return new JsonResponse($this->accounts->register((array) json_decode($request->getContent(), true), $request->attributes->get(Staff::REQUEST_ATTRIBUTE)['id']), JsonResponse::HTTP_CREATED);
        } catch (\InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        }
    }

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse($request->attributes->get(Staff::REQUEST_ATTRIBUTE));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->accounts->revoke(substr($request->headers->get('Authorization'), 7));

        return new JsonResponse(['revoked' => true]);
    }
}
