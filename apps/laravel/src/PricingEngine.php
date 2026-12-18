<?php

namespace App;

use InvalidArgumentException;

final class PricingEngine
{
    public function calculate(array $estimate, bool $member, bool $insured, ?string $promotion, int $taxBps): array
    {
        if (! $estimate || $taxBps < 0 || $taxBps > 10000) {
            throw new InvalidArgumentException('Invalid estimate or tax rate.');
        }
        $lines = [];
        $totals = ['labor' => 0, 'part' => 0];
        foreach ($estimate as $item) {
            $quantity = $item->quantity ?? 1;
            $kind = $item->kind ?? 'labor';
            if (! isset($totals[$kind]) || $quantity < 1 || $item->amount_cents < 1 || $item->amount_cents > intdiv(900_000_000_000_000, $quantity)) {
                throw new InvalidArgumentException('Invalid invoice line.');
            }
            $amount = $quantity * $item->amount_cents;
            $totals[$kind] += $amount;
            $subtotal = new Money($totals['labor'] + $totals['part']);
            $lines[] = [$kind, $item->name, $quantity, $item->amount_cents, $amount];
        }
        $balance = $subtotal;
        $discounts = [];
        foreach (['standard' => new StandardPricingStrategy, 'membership' => new MembershipPricingStrategy,
            'insurance' => new InsurancePricingStrategy, 'promotion' => new PromotionPricingStrategy] as $name => $strategy) {
            $context = new PricingContext($balance, $member, $insured, $promotion);
            if ($strategy->supports($context)) {
                $discount = $strategy->calculate($context);
                $discounts[$name] = $discount->cents;
                $balance = new Money($balance->cents - $discount->cents);
            }
        }
        if ($promotion !== null && ! isset($discounts['promotion'])) {
            throw new InvalidArgumentException('Unknown or incompatible promotion.');
        }
        $tax = $balance->percentage($taxBps)->cents;

        return [
            'labor_cents' => $totals['labor'], 'parts_cents' => $totals['part'],
            'subtotal_cents' => $subtotal->cents, 'discount_cents' => $subtotal->cents - $balance->cents,
            'discounts' => $discounts, 'tax_bps' => $taxBps, 'tax_cents' => $tax,
            'total_cents' => $balance->cents + $tax, 'lines' => $lines,
        ];
    }
}
