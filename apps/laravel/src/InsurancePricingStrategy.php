<?php

namespace App;

final class InsurancePricingStrategy implements PricingStrategyInterface
{
    public function supports(PricingContext $context): bool
    {
        return $context->insured;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(2000);
    }
}
