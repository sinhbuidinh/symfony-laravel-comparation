<?php

namespace App\Booking\Infrastructure;

use App\Booking\Application\AvailabilityCheckerInterface;
use App\Booking\Application\BookingRepositoryInterface;
use App\Booking\Infrastructure\Persistence\BookingRepository;
use Illuminate\Support\ServiceProvider;

final class BookingProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BookingRepositoryInterface::class, BookingRepository::class);
        $this->app->bind(AvailabilityCheckerInterface::class, BookingRepository::class);
    }
}
