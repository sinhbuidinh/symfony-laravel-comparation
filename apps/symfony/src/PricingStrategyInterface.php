<?php

namespace App;

interface PricingStrategyInterface
{
    public function supports(PricingContext $context): bool;

    public function calculate(PricingContext $context): Money;
}
