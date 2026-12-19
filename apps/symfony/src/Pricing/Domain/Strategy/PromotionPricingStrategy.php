<?php

namespace App\Pricing\Domain\Strategy;

use App\Pricing\Domain\Enum\PromotionCode;
use App\Pricing\Domain\PricingContext;
use App\Shared\Domain\Money;

final class PromotionPricingStrategy implements PricingStrategyInterface
{
    private const DISCOUNT_BPS = 500;

    public function supports(PricingContext $context): bool
    {
        return ! $context->insured && $context->promotion === PromotionCode::SaveFive;
    }

    public function calculate(PricingContext $context): Money
    {
        return $context->balance->percentage(self::DISCOUNT_BPS);
    }
}
