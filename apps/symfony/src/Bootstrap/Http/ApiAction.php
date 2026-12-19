<?php

namespace App\Bootstrap\Http;

use App\Booking\Presentation\Http\BookingController;
use App\Identity\Presentation\Http\AuthController;
use App\Inventory\Presentation\Http\InventoryCsvController;
use App\Inventory\Presentation\Http\SparePartController;
use App\Inventory\Presentation\Http\StockController;
use App\Invoice\Presentation\Http\InvoiceController;
use App\WorkOrder\Presentation\Http\WorkOrderController;
use App\Workshop\Presentation\Http\WorkshopController;

enum ApiAction: string
{
    case Login = AuthController::class.'::login';
    case Register = AuthController::class.'::register';
    case CurrentUser = AuthController::class.'::me';
    case Logout = AuthController::class.'::logout';

    case Live = HealthController::class.'::live';
    case Ready = HealthController::class.'::ready';

    case WorkOrders = WorkOrderController::class.'::orders';
    case ViewOrder = WorkOrderController::class.'::detail';
    case OrderHistory = WorkOrderController::class.'::history';
    case TransitionOrder = WorkOrderController::class.'::transition';
    case AssignMechanic = WorkOrderController::class.'::assign';

    case Bookings = BookingController::class.'::bookings';
    case CancelBooking = BookingController::class.'::cancel';
    case RescheduleBooking = BookingController::class.'::reschedule';
    case MechanicAvailability = BookingController::class.'::availability';

    case Customer = WorkshopController::class.'::customer';
    case Customers = WorkshopController::class.'::customers';
    case Vehicle = WorkshopController::class.'::vehicle';
    case Vehicles = WorkshopController::class.'::vehicles';

    case GenerateInvoice = InvoiceController::class.'::generate';
    case ViewInvoice = InvoiceController::class.'::detail';
    case VoidInvoice = InvoiceController::class.'::voidInvoice';

    case UploadImport = InventoryCsvController::class.'::upload';
    case ImportProgress = InventoryCsvController::class.'::progress';
    case ResumeImport = InventoryCsvController::class.'::resume';
    case ExportInventory = InventoryCsvController::class.'::export';
    case CreatePart = SparePartController::class.'::create';
    case UpdatePart = SparePartController::class.'::update';
    case StockBalance = StockController::class.'::balance';
    case StockLedger = StockController::class.'::ledger';
    case ChangeStock = StockController::class.'::stock';
}
