<?php

namespace App\Identity\Presentation\Http;

use App\Identity\Infrastructure\Security\AuthProvider;
use App\Identity\Infrastructure\Security\WorkshopPolicy;
use App\Shared\Presentation\ApiError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateStaff
{
    public function handle(Request $request, \Closure $next): Response
    {
        $user = $request->user(AuthProvider::GUARD);
        if (! $user) {
            return new JsonResponse(['type' => ApiError::Unauthenticated->value], JsonResponse::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
        }
        if (! Gate::forUser($user)->allows(WorkshopPolicy::ACCESS, $request)) {
            return ApiError::Forbidden->response('Access denied.');
        }

        return $next($request);
    }
}
