<?php

namespace App;

final class MembershipPricingStrategy implements PricingStrategyInterface
{
    public function supports(PricingContext $context): bool
    {
        return $context->member && ! $context->insured;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(1000);
    }
}
