<?php

namespace App\Workshop\Infrastructure;

use App\Workshop\Application\WorkshopRepositoryInterface;
use App\Workshop\Infrastructure\Persistence\WorkshopRepository;
use Illuminate\Support\ServiceProvider;

final class WorkshopProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WorkshopRepositoryInterface::class, WorkshopRepository::class);
    }
}
