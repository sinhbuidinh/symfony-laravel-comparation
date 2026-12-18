<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AuthProvider extends ServiceProvider
{
    public const GUARD = 'staff';

    public function boot(): void
    {
        Auth::viaRequest(self::GUARD, function (Request $request) {
            if (! preg_match('/^Bearer ([a-f0-9]{64})$/iD', $request->header('Authorization', ''), $matches)) {
                return null;
            }

            return (new Accounts)->resolveHash(hash('sha256', $matches[1]));
        });
        Gate::policy(Request::class, WorkshopPolicy::class);
    }
}
