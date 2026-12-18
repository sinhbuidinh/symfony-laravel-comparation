<?php

use App\BookingController;
use App\HealthController;
use App\InventoryController;
use App\InvoiceController;
use App\WorkOrderController;
use App\WorkshopController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(using: function () {
        Route::post('/api/spare-parts', [InventoryController::class, 'create']);
        Route::patch('/api/spare-parts/{id}', [InventoryController::class, 'update']);
        Route::get('/api/spare-parts/{id}/balance', [InventoryController::class, 'balance']);
        Route::get('/api/spare-parts/{id}/ledger', [InventoryController::class, 'ledger']);
        Route::post('/api/spare-parts/{id}/{operation}', [InventoryController::class, 'stock'])->where('operation', 'receive|reserve|consume|release|return');
        Route::post('/api/work-orders/{id}/invoice', [InvoiceController::class, 'generate']);
        Route::get('/api/invoices/{id}', [InvoiceController::class, 'detail']);
        Route::post('/api/invoices/{id}/void', [InvoiceController::class, 'voidInvoice']);
        Route::match(['GET', 'POST'], '/api/work-orders', [WorkOrderController::class, 'orders']);
        Route::match(['GET'], '/api/work-orders/{id}', [WorkOrderController::class, 'detail']);
        Route::match(['GET'], '/api/work-orders/{id}/history', [WorkOrderController::class, 'history']);
        Route::match(['POST'], '/api/work-orders/{id}/assignments', [WorkOrderController::class, 'assign']);
        Route::match(['POST'], '/api/work-orders/{id}/transitions', [WorkOrderController::class, 'transition']);
        Route::match(['GET', 'POST'], '/api/bookings', [BookingController::class, 'bookings']);
        Route::match(['GET'], '/api/bookings/{id}', [BookingController::class, 'bookings']);
        Route::match(['POST'], '/api/bookings/{id}/cancel', [BookingController::class, 'cancel']);
        Route::match(['POST'], '/api/bookings/{id}/reschedule', [BookingController::class, 'reschedule']);
        Route::match(['GET'], '/api/mechanics/{id}/availability', [BookingController::class, 'availability']);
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
