<?php

namespace App\Pricing\Domain\Strategy;

use App\Pricing\Domain\PricingContext;
use App\Shared\Domain\Money;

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
