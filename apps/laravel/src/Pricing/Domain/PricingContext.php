<?php

namespace App\Pricing\Domain;

use App\Pricing\Domain\Enum\PromotionCode;
use App\Shared\Domain\Money;

final readonly class PricingContext
{
    public function __construct(
        public Money $balance,
        public bool $member,
        public bool $insured,
        public ?PromotionCode $promotion,
    ) {}
}
