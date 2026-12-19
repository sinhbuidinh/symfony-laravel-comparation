<?php

namespace App;

use App\Invoice\Application\InvoiceStore;
use App\Invoice\Infrastructure\Persistence\InvoiceRepository;
use Illuminate\Support\ServiceProvider;

final class InvoiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(InvoiceStore::class, InvoiceRepository::class);
    }
}
