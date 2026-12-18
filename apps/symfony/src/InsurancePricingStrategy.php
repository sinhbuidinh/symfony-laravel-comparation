<?php

namespace App;

final class InsurancePricingStrategy implements PricingStrategyInterface
{
    private const DISCOUNT_BPS = 2000;

    public function supports(PricingContext $context): bool
    {
        return $context->insured;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(self::DISCOUNT_BPS);
    }
}
