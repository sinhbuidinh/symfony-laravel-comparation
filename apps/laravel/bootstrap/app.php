<?php

use App\Bootstrap\Http\ApiAction;
use App\Identity\Presentation\Http\AuthenticateStaff;
use App\Inventory\Domain\Enum\StockOperation;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(using: function () {
        Route::get('/health/live', ApiAction::Live->value);
        Route::get('/health/ready', ApiAction::Ready->value);
        Route::post('/api/auth/login', ApiAction::Login->value);
        Route::middleware(AuthenticateStaff::class)->group(function () {
            Route::post('/api/auth/register', ApiAction::Register->value);
            Route::get('/api/auth/me', ApiAction::CurrentUser->value);
            Route::post('/api/auth/logout', ApiAction::Logout->value);
            Route::post('/api/import-batches', ApiAction::UploadImport->value);
            Route::get('/api/import-batches/{batchId}', ApiAction::ImportProgress->value);
            Route::post('/api/import-batches/{batchId}/resume', ApiAction::ResumeImport->value);
            Route::get('/api/inventory.csv', ApiAction::ExportInventory->value);
            Route::post('/api/spare-parts', ApiAction::CreatePart->value);
            Route::patch('/api/spare-parts/{id}', ApiAction::UpdatePart->value);
            Route::get('/api/spare-parts/{id}/balance', ApiAction::StockBalance->value);
            Route::get('/api/spare-parts/{id}/ledger', ApiAction::StockLedger->value);
            Route::post('/api/spare-parts/{id}/{operation}', ApiAction::ChangeStock->value)->whereIn('operation', StockOperation::cases());
            Route::post('/api/work-orders/{id}/invoice', ApiAction::GenerateInvoice->value);
            Route::get('/api/invoices/{id}', ApiAction::ViewInvoice->value);
            Route::post('/api/invoices/{id}/void', ApiAction::VoidInvoice->value);
            Route::match([Request::METHOD_GET, Request::METHOD_POST], '/api/work-orders', ApiAction::WorkOrders->value);
            Route::match([Request::METHOD_GET], '/api/work-orders/{id}', ApiAction::ViewOrder->value);
            Route::match([Request::METHOD_GET], '/api/work-orders/{id}/history', ApiAction::OrderHistory->value);
            Route::match([Request::METHOD_POST], '/api/work-orders/{id}/assignments', ApiAction::AssignMechanic->value);
            Route::match([Request::METHOD_POST], '/api/work-orders/{id}/transitions', ApiAction::TransitionOrder->value);
            Route::match([Request::METHOD_GET, Request::METHOD_POST], '/api/bookings', ApiAction::Bookings->value);
            Route::match([Request::METHOD_GET], '/api/bookings/{id}', ApiAction::Bookings->value);
            Route::match([Request::METHOD_POST], '/api/bookings/{id}/cancel', ApiAction::CancelBooking->value);
            Route::match([Request::METHOD_POST], '/api/bookings/{id}/reschedule', ApiAction::RescheduleBooking->value);
            Route::match([Request::METHOD_GET], '/api/mechanics/{id}/availability', ApiAction::MechanicAvailability->value);
            Route::match([Request::METHOD_GET, Request::METHOD_POST], '/api/customers', ApiAction::Customers->value);
            Route::match([Request::METHOD_GET, Request::METHOD_PATCH], '/api/customers/{id}', ApiAction::Customer->value);
            Route::match([Request::METHOD_GET, Request::METHOD_POST], '/api/customers/{id}/vehicles', ApiAction::Vehicles->value);
            Route::match([Request::METHOD_GET, Request::METHOD_PATCH], '/api/vehicles/{id}', ApiAction::Vehicle->value);
        });
    })
    ->withMiddleware()
    ->withExceptions()
    ->create();
