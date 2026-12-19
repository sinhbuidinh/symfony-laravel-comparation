<?php

namespace App\Pricing\Domain\Enum;

enum DiscountType: string
{
    case Standard = 'standard';
    case Membership = 'membership';
    case Insurance = 'insurance';
    case Promotion = 'promotion';
}
