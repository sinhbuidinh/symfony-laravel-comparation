<?php

namespace App\Pricing\Domain\Strategy;

use App\Pricing\Domain\PricingContext;
use App\Shared\Domain\Money;

interface PricingStrategyInterface
{
    public function supports(PricingContext $context): bool;

    public function calculate(PricingContext $context): Money;
}
