<?php

namespace App;

enum BookingStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}
