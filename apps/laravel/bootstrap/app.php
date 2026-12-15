<?php

use App\HealthController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(using: function () {
        Route::get('/health/live', [HealthController::class, 'live']);
        Route::get('/health/ready', [HealthController::class, 'ready']);
    })
    ->withMiddleware()
    ->withExceptions()
    ->create();
