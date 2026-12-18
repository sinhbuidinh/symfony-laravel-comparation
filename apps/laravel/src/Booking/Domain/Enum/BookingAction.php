<?php

namespace App\Booking\Domain\Enum;

enum BookingAction: string
{
    case Create = 'create';
    case Cancel = 'cancel';
    case Reschedule = 'reschedule';
}
