<?php

namespace App\Notification\Infrastructure;

use App\Notification\Application\Outbox;
use App\Notification\Infrastructure\Persistence\PostgresOutbox;
use Illuminate\Support\ServiceProvider;

final class NotificationProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Outbox::class, static fn () => PostgresOutbox::connect());
    }
}
