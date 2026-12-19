# Pricing and Invoice

[Requirement 04](../../requirements/04-pricing-invoice.md) covers both modules. Pricing started at `43f32f9` with Symfony FrameworkBundle 7.4.27 and Laravel Framework 13.46.0 on PHP 8.4.28 in Docker with PostgreSQL 16.

## Pricing

[Symfony](../../../apps/symfony/src/Pricing/) and [Laravel](../../../apps/laravel/src/Pricing/) each own a separate plain PHP implementation. GenerateInvoice calls CalculatePrice once inside the invoice transaction. See [Invoice](#invoice) for wiring and persistence.

CalculatePrice converts promotion strings to PromotionCode. PricingEngine validates integer units and quantities before multiplication, checks cumulative subtotals with Money and returns ordered snapshots. WorkOrder and Invoice use Pricing's public LineKind values. App\Shared\Domain\Money supplies the common limits and rounding rules. Fractional cents and quantities now fail validation instead of relying on PHP coercion. WorkOrder already requires integers.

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

Both [Symfony](../../../apps/symfony/src/Invoice/) and [Laravel](../../../apps/laravel/src/Invoice/) completed [phases 1 through 7](../../implementation/architecture/invoice/README.md) in the working tree based on 75f26e9.

Phase 1 traced POST /api/work-orders/{id}/invoice (201), GET /api/invoices/{id} (200) and POST /api/invoices/{id}/void (200). Admins and managers can use all three. Receptionists can issue and read. Writes use the authenticated staff ID. Both baseline suites passed 35 tests and 594 assertions each.

Phase 2 moved InvoiceStatus, its WorkOrder import the controller and the repository. Both ApiAction enums point to the new controller. Symfony needed a test cache refresh after the move (docker compose exec -T -e APP_ENV=test symfony php bin/console cache:clear). Both apps passed vendor/bin/phpunit tests/InvoiceTest.php after the move and again after phases 3 through 5 together (2 tests, 22 assertions each). Shared Input already handled validation. Promotion and reason checks follow the unpaid check to preserve error precedence.

Laravel binds InvoiceStore in InvoiceProvider. Symfony explicitly registers the alias, use cases and CalculatePrice. GenerateInvoice resolves INVOICE_TAX_BPS (default 1000). VoidInvoice and GetInvoice read stored discounts and lines ordered by ID. See the [transaction boundary](../../implementation/architecture/invoice/README.md#transaction-boundary) for the cross-module SQL exception. No CLI caller or schema change was needed.

### Invoice verification

Phases 6 and 7 used the InvoiceTest files linked above and plain PHP [Symfony](../../../apps/symfony/tests/InvoiceLifecycleTest.php) and [Laravel](../../../apps/laravel/tests/InvoiceLifecycleTest.php) lifecycle tests.

| ID | Test and fixture | Symfony | Laravel |
|---|---|---|---|
| 04I-01 | test_invoice_snapshot issues Fit and two Belts for a member with SAVE5. Subtotal 200, discounts 20 and 9, tax 17, total 188. | Pass | Pass |
| 04I-02 | test_invoice_order_guards_and_duplicate_race rejects draft and paid orders with 409 and zero rows. test_paid_order_is_ineligible isolates the paid rule. | Pass | Pass |
| 04I-03 | test_invoice_order_guards_and_duplicate_race observes two PostgreSQL lock waiters, then one 201, one 409 and one invoice. | Pass | Pass |
| 04I-04 | test_invoice_snapshot fails the second item with a null description. The header rolls back and a retry succeeds. | Pass | Pass |
| 04I-05 | test_invoice_snapshot changes description, quantity and price. GET returns the original snapshot. | Pass | Pass |
| 04I-06 | test_invoice_snapshot checks missing reason, receptionist denial, admin audit fields, unchanged lines and repeat conflict. test_void_is_final isolates the status guard. | Pass | Pass |

test_invoice_error_responses covers malformed input and missing records. Baseline and final checks ran sh scripts/test-symfony.sh, sh scripts/test-laravel.sh and sh scripts/contract-tests.sh. Each final suite passed 38 tests and 614 assertions. All four health probes passed. No remaining blockers. Continue with [Identity](../../implementation/architecture/identity/README.md).
