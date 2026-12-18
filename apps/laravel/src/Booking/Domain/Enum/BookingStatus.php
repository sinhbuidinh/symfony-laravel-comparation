<?php

namespace App\Booking\Domain\Enum;

enum BookingStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}
