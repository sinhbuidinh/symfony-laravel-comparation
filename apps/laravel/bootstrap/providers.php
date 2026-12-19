<?php

use App\Booking\Infrastructure\BookingProvider;
use App\Identity\Infrastructure\Security\AuthProvider;
use App\Inventory\Infrastructure\InventoryProvider;
use App\Invoice\Infrastructure\InvoiceProvider;
use App\Notification\Infrastructure\NotificationProvider;
use App\WorkOrder\Infrastructure\WorkOrderProvider;
use App\Workshop\Infrastructure\WorkshopProvider;

return [AuthProvider::class, BookingProvider::class, InventoryProvider::class, InvoiceProvider::class, NotificationProvider::class, WorkOrderProvider::class, WorkshopProvider::class];
