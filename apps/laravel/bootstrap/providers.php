<?php

use App\BookingProvider;
use App\Identity\Infrastructure\Security\AuthProvider;
use App\InventoryProvider;
use App\InvoiceProvider;
use App\WorkOrderProvider;
use App\WorkshopProvider;

return [AuthProvider::class, BookingProvider::class, InventoryProvider::class, InvoiceProvider::class, WorkOrderProvider::class, WorkshopProvider::class];
