<?php

namespace App\Identity\Presentation\Http;

use App\Identity\Application\AuthenticateUser;
use App\Identity\Application\RegisterUser;
use App\Identity\Application\RevokeSession;
use App\Shared\Presentation\ApiError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class AuthController
{
    public function __construct(private RegisterUser $registration, private AuthenticateUser $authentication, private RevokeSession $revocation) {}

    public function login(Request $request): JsonResponse
    {
        $result = $this->authentication->login((array) json_decode($request->getContent(), true));

        return new JsonResponse($result ?? ['type' => ApiError::Unauthenticated->value], $result ? JsonResponse::HTTP_OK : JsonResponse::HTTP_UNAUTHORIZED, ['Cache-Control' => 'no-store']);
    }

    public function register(Request $request): JsonResponse
    {
        try {
            return new JsonResponse($this->registration->register((array) json_decode($request->getContent(), true), $request->attributes->get(StaffContext::REQUEST_ATTRIBUTE)['id']), JsonResponse::HTTP_CREATED);
        } catch (\InvalidArgumentException $e) {
            return ApiError::ValidationError->response($e->getMessage());
        }
    }

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse($request->attributes->get(StaffContext::REQUEST_ATTRIBUTE));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->revocation->revoke(substr($request->headers->get('Authorization'), 7));

        return new JsonResponse(['revoked' => true]);
    }
}
