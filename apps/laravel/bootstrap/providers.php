<?php

use App\BookingProvider;
use App\Identity\Infrastructure\Security\AuthProvider;
use App\InventoryProvider;
use App\InvoiceProvider;
use App\NotificationProvider;
use App\WorkOrderProvider;
use App\WorkshopProvider;

return [AuthProvider::class, BookingProvider::class, InventoryProvider::class, InvoiceProvider::class, NotificationProvider::class, WorkOrderProvider::class, WorkshopProvider::class];
