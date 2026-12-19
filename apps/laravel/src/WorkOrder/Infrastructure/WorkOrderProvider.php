<?php

namespace App\WorkOrder\Infrastructure;

use App\WorkOrder\Application\WorkOrderStore;
use App\WorkOrder\Infrastructure\Persistence\WorkOrderRepository;
use Illuminate\Support\ServiceProvider;

final class WorkOrderProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WorkOrderStore::class, WorkOrderRepository::class);
    }
}
