<?php

namespace App\Booking\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class BookingInterval
{
    public function __construct(public DateTimeImmutable $start, public DateTimeImmutable $end)
    {
        if ($start >= $end) {
            throw new InvalidArgumentException('starts_at must precede ends_at.');
        }
    }
}
