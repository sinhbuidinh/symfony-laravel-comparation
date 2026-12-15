<?php

namespace App;

use DateTimeImmutable;

interface AvailabilityCheckerInterface
{
    public function isAvailable(string $mechanicId, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): bool;
}
