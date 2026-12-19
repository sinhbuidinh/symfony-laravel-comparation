<?php

use App\Pricing\Application\CalculatePrice;
use App\Pricing\Domain\Enum\DiscountType;
use App\Pricing\Domain\Enum\PromotionCode;
use App\Pricing\Domain\PricingContext;
use App\Pricing\Domain\Strategy\InsurancePricingStrategy;
use App\Pricing\Domain\Strategy\MembershipPricingStrategy;
use App\Pricing\Domain\Strategy\PromotionPricingStrategy;
use App\Pricing\Domain\Strategy\StandardPricingStrategy;
use App\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

final class PricingTest extends TestCase
{
    public function test_estimate_snapshot(): void
    {
        $estimate = [
            (object) ['name' => 'Fit', 'amount_cents' => 100],
            (object) ['name' => 'Belt', 'amount_cents' => 50, 'kind' => 'part', 'quantity' => 2],
        ];
        self::assertSame([
            'labor_cents' => 100, 'parts_cents' => 100, 'subtotal_cents' => 200,
            'discount_cents' => 29, 'discounts' => ['membership' => 20, 'promotion' => 9],
            'tax_bps' => 1000, 'tax_cents' => 17, 'total_cents' => 188,
            'lines' => [['labor', 'Fit', 1, 100, 100], ['part', 'Belt', 2, 50, 100]],
        ], (new CalculatePrice)->calculate($estimate, true, false, 'SAVE5', 1000));
    }

    public function test_strategy_contract(): void
    {
        $balance = new Money(100);
        $standard = new PricingContext($balance, false, false, null);
        $member = new PricingContext($balance, true, false, PromotionCode::SaveFive);
        $insured = new PricingContext($balance, true, true, PromotionCode::SaveFive);
        foreach ([
            [new StandardPricingStrategy, $standard, $member, 0],
            [new MembershipPricingStrategy, $member, $insured, 10],
            [new InsurancePricingStrategy, $insured, $member, 20],
            [new PromotionPricingStrategy, $member, $insured, 5],
        ] as [$strategy, $eligible, $excluded, $cents]) {
            self::assertTrue($strategy->supports($eligible));
            self::assertFalse($strategy->supports($excluded));
            self::assertSame($cents, $strategy->calculate($eligible)->cents);
        }
    }

    public function test_strategy_selection(): void
    {
        $estimate = [(object) ['name' => 'Fit', 'amount_cents' => 100]];
        foreach ([
            [false, false, null, ['standard' => 0]],
            [true, false, null, ['membership' => 10]],
            [true, true, null, ['insurance' => 20]],
            [false, false, 'SAVE5', ['promotion' => 5]],
        ] as [$member, $insured, $promotion, $expected]) {
            $price = (new CalculatePrice)->calculate($estimate, $member, $insured, $promotion, 10000);
            self::assertSame($expected, $price['discounts']);
            self::assertSame(100 - array_sum($expected), $price['tax_cents']);
        }
    }

    public function test_invalid_promotions(): void
    {
        foreach ([[false, 'UNKNOWN'], [true, 'SAVE5']] as [$insured, $promotion]) {
            try {
                (new CalculatePrice)->calculate([(object) ['name' => 'Fit', 'amount_cents' => 100]], true, $insured, $promotion, 0);
                self::fail('Invalid promotion accepted');
            } catch (InvalidArgumentException $e) {
                self::assertSame('Unknown or incompatible promotion.', $e->getMessage());
            }
        }
    }

    public function test_pricing_limits(): void
    {
        $line = (object) ['name' => 'Fit', 'amount_cents' => Money::MAX_CENTS];
        $invalid = [
            [[(object) ['name' => 'Fit', 'amount_cents' => 1.5]], 0],
            [[(object) ['name' => 'Fit', 'amount_cents' => 1, 'quantity' => 1.5]], 0],
            [[], 0],
            [[$line], -1],
            [[(object) ['name' => 'Fit', 'amount_cents' => 1, 'kind' => 'fee']], 0],
            [[(object) ['name' => 'Fit', 'amount_cents' => 1, 'quantity' => 0]], 0],
            [[(object) ['name' => 'Fit', 'amount_cents' => Money::MAX_CENTS, 'quantity' => 2]], 0],
            [[$line], Money::BASIS_POINTS + 1],
            [[(object) ['name' => 'Fit', 'amount_cents' => 0]], 0],
            [[$line, $line], 0],
        ];
        foreach ($invalid as [$lines, $tax]) {
            try {
                (new CalculatePrice)->calculate($lines, false, false, null, $tax);
                self::fail('Invalid pricing input accepted');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_rounding_and_priority(): void
    {
        $engine = new CalculatePrice;
        $estimate = [(object) ['name' => 'Fit', 'amount_cents' => 5]];
        self::assertSame(1, $engine->calculate($estimate, false, false, null, 1000)['tax_cents']);
        self::assertSame(0, $engine->calculate($estimate, false, false, null, 999)['tax_cents']);
        self::assertSame([DiscountType::Insurance->value => 1], $engine->calculate($estimate, true, true, null, 0)['discounts']);
        self::assertSame([DiscountType::Membership->value => 1, DiscountType::Promotion->value => 0], $engine->calculate($estimate, true, false, PromotionCode::SaveFive->value, 0)['discounts']);
    }
}
