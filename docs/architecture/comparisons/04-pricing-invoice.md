# Pricing and Invoice

[Requirement 04](../../requirements/04-pricing-invoice.md) covers both modules. Pricing started at `43f32f9` with Symfony FrameworkBundle 7.4.27 and Laravel Framework 13.46.0 on PHP 8.4.28 in Docker with PostgreSQL 16.

## Pricing

[Symfony](../../../apps/symfony/src/Pricing/) and [Laravel](../../../apps/laravel/src/Pricing/) each own a separate plain PHP implementation. InvoiceRepository::issue reads the locked order, decodes the estimate and resolves INVOICE_TAX_BPS. It passes those values to CalculatePrice before inserting the invoice and its lines in the same transaction. Laravel resolves the repository through its container. Symfony registers it explicitly. The constructor default also supports direct repository tests. No route, permission, provider, CLI or SQL changes were needed.

CalculatePrice converts promotion strings to PromotionCode. PricingEngine validates integer units and quantities before multiplication, checks cumulative subtotals with Money and returns ordered snapshots. WorkOrder and Invoice use Pricing's public LineKind values. App\Money remains shared. Fractional cents and quantities now fail validation instead of relying on PHP coercion. WorkOrder already requires integers.

Standard returns zero when no discount applies. Insurance gives 20% and excludes membership and promotions. Otherwise membership takes 10% before SAVE5 takes 5% of the remainder. Each percentage rounds half up to cents. Tax uses the discounted balance at 0 through 10,000 basis points.

## Verification

The same scenarios run in [Symfony PricingTest](../../../apps/symfony/tests/PricingTest.php) and [Laravel PricingTest](../../../apps/laravel/tests/PricingTest.php). The database checks live in [Symfony InvoiceTest](../../../apps/symfony/tests/InvoiceTest.php) and [Laravel InvoiceTest](../../../apps/laravel/tests/InvoiceTest.php).

| Scenario | Test and fixture | Symfony | Laravel |
|---|---|---|---|
| 04P-01 | test_estimate_snapshot checks the full array for Fit at 100 and two Belts at 50. Discounts of 20 and 9 leave 171, tax is 17 and total is 188. | Pass | Pass |
| 04P-02 | test_strategy_contract and test_strategy_selection check eligible and excluded contexts and all four amounts on 100 cents. | Pass | Pass |
| 04P-03 | test_rounding_and_priority and test_estimate_snapshot check insurance priority and ordered discount keys. | Pass | Pass |
| 04P-04 | test_invalid_promotions checks UNKNOWN and insured SAVE5. test_invoice_snapshot checks HTTP 422, rollback and a subsequent successful issue. | Pass | Pass |
| 04P-05 | test_rounding_and_priority and test_strategy_selection cover five cents at 999 and 1,000 basis points plus zero and full tax. | Pass | Pass |
| 04P-06 | test_pricing_limits covers empty estimates, unknown kinds, invalid units, rates, line multiplication and subtotal overflow. | Pass | Pass |

Phases 1 through 3 ran `vendor/bin/phpunit tests/PricingTest.php` inside each container against the original engine and after each namespace move (5 tests, 23 assertions each). Phases 4 and 5 introduced the public operation and switched Invoice together. The focused suite passed with 25 assertions and then 37 across six tests after direct strategy coverage. Health checks passed at each checkpoint.

Phases 6 and 7 passed in both apps. The baseline and final working tree passed `sh scripts/test-symfony.sh`, `sh scripts/test-laravel.sh` and `sh scripts/contract-tests.sh`. Intermediate moves used focused tests and health checks. Symfony line coverage went from 97.43% to 97.46% and Laravel from 97.70% to 97.73%. Both final reports include CalculatePrice. No legacy pricing imports remain.

## Invoice

No Pricing blockers remain. Start [Invoice phase 1](../../implementation/architecture/invoice/README.md) with the existing persistence fixtures.
