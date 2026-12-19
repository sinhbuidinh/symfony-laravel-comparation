<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Application\GetCurrentUser;
use App\Shared\Presentation\ApiError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class StaffProvider implements AccessDeniedHandlerInterface, AccessTokenHandlerInterface, AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface, UserProviderInterface
{
    public function __construct(private GetCurrentUser $currentUser) {}

    public function getUserBadgeFrom(string $accessToken): UserBadge
    {
        return new UserBadge(hash('sha256', $accessToken));
    }

    public function loadUserByIdentifier(string $identifier): Staff
    {
        return new Staff($this->currentUser->resolveHash($identifier) ?? throw new UserNotFoundException);
    }

    public function supportsClass(string $class): bool
    {
        return $class === Staff::class;
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        throw new \LogicException('Stateless firewall');
    }

    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return new JsonResponse(['type' => ApiError::Unauthenticated->value], JsonResponse::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        return $this->start($request);
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): JsonResponse
    {
        return ApiError::Forbidden->response('Access denied.');
    }
}
