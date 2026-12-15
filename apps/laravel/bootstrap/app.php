<?php

use App\HealthController;
use App\WorkshopController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(using: function () {
        Route::get('/health/live', [HealthController::class, 'live']);
        Route::get('/health/ready', [HealthController::class, 'ready']);
        Route::match(['GET', 'POST'], '/api/customers', [WorkshopController::class, 'customers']);
        Route::match(['GET', 'PATCH'], '/api/customers/{id}', [WorkshopController::class, 'customer']);
        Route::match(['GET', 'POST'], '/api/customers/{id}/vehicles', [WorkshopController::class, 'vehicles']);
        Route::match(['GET', 'PATCH'], '/api/vehicles/{id}', [WorkshopController::class, 'vehicle']);
    })
    ->withMiddleware()
    ->withExceptions()
    ->create();
