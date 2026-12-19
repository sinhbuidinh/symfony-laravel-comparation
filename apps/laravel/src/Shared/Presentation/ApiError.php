<?php

namespace App\Shared\Presentation;

use Symfony\Component\HttpFoundation\JsonResponse;

enum ApiError: string
{
    case ValidationError = 'validation_error';
    case NotFound = 'not_found';
    case Unauthenticated = 'unauthenticated';
    case Forbidden = 'forbidden';
    case Conflict = 'conflict';

    public function response(string $message): JsonResponse
    {
        $status = match ($this) {
            self::ValidationError => JsonResponse::HTTP_UNPROCESSABLE_ENTITY,
            self::NotFound => JsonResponse::HTTP_NOT_FOUND,
            self::Unauthenticated => JsonResponse::HTTP_UNAUTHORIZED,
            self::Forbidden => JsonResponse::HTTP_FORBIDDEN,
            self::Conflict => JsonResponse::HTTP_CONFLICT,
        };

        return new JsonResponse(['type' => $this->value, 'message' => $message], $status);
    }
}
