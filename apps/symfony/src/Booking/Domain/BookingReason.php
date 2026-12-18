<?php

namespace App\Booking\Domain;

use InvalidArgumentException;

final readonly class BookingReason
{
    public string $value;

    public function __construct(string $reason)
    {
        if (trim($reason) === '' || str_contains($reason, "\0")) {
            throw new InvalidArgumentException('A reason is required.');
        }
        $this->value = trim($reason);
    }
}
