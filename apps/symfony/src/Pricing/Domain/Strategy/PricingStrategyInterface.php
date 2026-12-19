<?php

namespace App\Pricing\Domain\Strategy;

use App\Money;
use App\Pricing\Domain\PricingContext;

interface PricingStrategyInterface
{
    public function supports(PricingContext $context): bool;

    public function calculate(PricingContext $context): Money;
}
