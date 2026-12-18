<?php

namespace App;

final class PromotionPricingStrategy implements PricingStrategyInterface
{
    private const DISCOUNT_BPS = 500;

    public function supports(PricingContext $context): bool
    {
        return ! $context->insured && $context->promotion === PromotionCode::SaveFive->value;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(self::DISCOUNT_BPS);
    }
}
