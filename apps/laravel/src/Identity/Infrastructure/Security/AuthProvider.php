<?php

namespace App\Identity\Infrastructure\Security;

use App\Identity\Application\Credentials;
use App\Identity\Application\GetCurrentUser;
use App\Identity\Application\SessionStore;
use App\Identity\Application\StaffStore;
use App\Identity\Infrastructure\Persistence\IdentityRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AuthProvider extends ServiceProvider
{
    public const GUARD = 'staff';

    public function register(): void
    {
        $this->app->bind(StaffStore::class, IdentityRepository::class);
        $this->app->bind(SessionStore::class, IdentityRepository::class);
        $this->app->bind(Credentials::class, NativeCredentials::class);
    }

    public function boot(): void
    {
        Auth::viaRequest(self::GUARD, function (Request $request) {
            if (! preg_match('/^Bearer ([a-f0-9]{64})$/iD', $request->header('Authorization', ''), $matches)) {
                return null;
            }

            $identity = $this->app->make(GetCurrentUser::class)->resolveHash(hash('sha256', $matches[1]));

            return $identity ? new Staff($identity) : null;
        });
        Gate::policy(Request::class, WorkshopPolicy::class);
    }
}
