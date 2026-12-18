<?php

namespace App;

enum DiscountType: string
{
    case Standard = 'standard';
    case Membership = 'membership';
    case Insurance = 'insurance';
    case Promotion = 'promotion';
}
