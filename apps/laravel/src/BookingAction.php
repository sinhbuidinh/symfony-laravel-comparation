<?php

namespace App;

enum BookingAction: string
{
    case Create = 'create';
    case Cancel = 'cancel';
    case Reschedule = 'reschedule';
}
