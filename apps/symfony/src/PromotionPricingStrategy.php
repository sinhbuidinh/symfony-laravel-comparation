<?php

namespace App;

final class PromotionPricingStrategy implements PricingStrategyInterface
{
    public function supports(PricingContext $context): bool
    {
        return ! $context->insured && $context->promotion === 'SAVE5';
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(500);
    }
}
