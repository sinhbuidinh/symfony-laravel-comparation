<?php

namespace App\Pricing\Domain;

use App\Pricing\Domain\Enum\DiscountType;
use App\Pricing\Domain\Enum\LineKind;
use App\Pricing\Domain\Enum\PromotionCode;
use App\Pricing\Domain\Strategy\InsurancePricingStrategy;
use App\Pricing\Domain\Strategy\MembershipPricingStrategy;
use App\Pricing\Domain\Strategy\PromotionPricingStrategy;
use App\Pricing\Domain\Strategy\StandardPricingStrategy;
use App\Shared\Domain\Money;
use InvalidArgumentException;

final class PricingEngine
{
    public function calculate(array $estimate, bool $member, bool $insured, ?PromotionCode $promotion, int $taxBps): array
    {
        if (! $estimate || $taxBps < 0 || $taxBps > Money::BASIS_POINTS) {
            throw new InvalidArgumentException('Invalid estimate or tax rate.');
        }
        $lines = [];
        $totals = [LineKind::Labor->value => 0, LineKind::Part->value => 0];
        foreach ($estimate as $item) {
            $quantity = $item->quantity ?? 1;
            $kind = $item->kind ?? LineKind::Labor->value;
            $kind = is_string($kind) ? LineKind::tryFrom($kind) : null;
            $unit = $item->amount_cents ?? null;
            if ($kind === null || ! is_int($quantity) || $quantity < 1
                || ! is_int($unit) || $unit < 1 || $unit > intdiv(Money::MAX_CENTS, $quantity)) {
                throw new InvalidArgumentException('Invalid invoice line.');
            }
            $amount = $quantity * $unit;
            $totals[$kind->value] += $amount;
            $subtotal = new Money($totals[LineKind::Labor->value] + $totals[LineKind::Part->value]);
            $lines[] = [$kind->value, $item->name, $quantity, $unit, $amount];
        }
        $balance = $subtotal;
        $discounts = [];
        foreach ([
            DiscountType::Standard->value => new StandardPricingStrategy,
            DiscountType::Membership->value => new MembershipPricingStrategy,
            DiscountType::Insurance->value => new InsurancePricingStrategy,
            DiscountType::Promotion->value => new PromotionPricingStrategy,
        ] as $name => $strategy) {
            $context = new PricingContext($balance, $member, $insured, $promotion);
            if ($strategy->supports($context)) {
                $discount = $strategy->calculate($context);
                $discounts[$name] = $discount->cents;
                $balance = new Money($balance->cents - $discount->cents);
            }
        }
        if ($promotion !== null && ! isset($discounts[DiscountType::Promotion->value])) {
            throw new InvalidArgumentException('Unknown or incompatible promotion.');
        }
        $tax = $balance->percentage($taxBps)->cents;

        return [
            'labor_cents' => $totals[LineKind::Labor->value], 'parts_cents' => $totals[LineKind::Part->value],
            'subtotal_cents' => $subtotal->cents, 'discount_cents' => $subtotal->cents - $balance->cents,
            'discounts' => $discounts, 'tax_bps' => $taxBps, 'tax_cents' => $tax,
            'total_cents' => $balance->cents + $tax, 'lines' => $lines,
        ];
    }
}
