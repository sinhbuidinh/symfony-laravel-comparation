<?php

namespace App\Pricing\Domain\Strategy;

use App\Money;
use App\Pricing\Domain\PricingContext;

final class StandardPricingStrategy implements PricingStrategyInterface
{
    public function supports(PricingContext $context): bool
    {
        return ! $context->member && ! $context->insured && $context->promotion === null;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(0);
    }
}
