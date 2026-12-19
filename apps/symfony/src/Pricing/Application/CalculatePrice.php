<?php

namespace App\Pricing\Application;

use App\Pricing\Domain\Enum\PromotionCode;
use App\Pricing\Domain\PricingEngine;
use InvalidArgumentException;

final readonly class CalculatePrice
{
    public function __construct(private PricingEngine $engine = new PricingEngine) {}

    public function calculate(array $estimate, bool $member, bool $insured, ?string $promotion, int $taxBps): array
    {
        $code = $promotion === null ? null : PromotionCode::tryFrom($promotion);
        if ($promotion !== null && $code === null) {
            throw new InvalidArgumentException('Unknown or incompatible promotion.');
        }

        return $this->engine->calculate($estimate, $member, $insured, $code, $taxBps);
    }
}
