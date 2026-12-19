<?php

namespace App\Booking\Application;

use DateTimeImmutable;

interface AvailabilityCheckerInterface
{
    public function isAvailable(string $mechanicId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): bool;
}
