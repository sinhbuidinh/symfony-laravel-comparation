<?php

namespace App\Pricing\Domain;

use App\Money;
use App\Pricing\Domain\Enum\PromotionCode;

final readonly class PricingContext
{
    public function __construct(
        public Money $balance,
        public bool $member,
        public bool $insured,
        public ?PromotionCode $promotion,
    ) {}
}
