<?php

namespace App\Pricing\Domain\Strategy;

use App\Pricing\Domain\PricingContext;
use App\Shared\Domain\Money;

final class MembershipPricingStrategy implements PricingStrategyInterface
{
    private const DISCOUNT_BPS = 1000;

    public function supports(PricingContext $context): bool
    {
        return $context->member && ! $context->insured;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(self::DISCOUNT_BPS);
    }
}
