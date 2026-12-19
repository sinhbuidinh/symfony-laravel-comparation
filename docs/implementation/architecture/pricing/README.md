# Pricing migration

**Complete | Step 5 of 9.** See the [verification results](../../../architecture/comparisons/04-pricing-invoice.md#verification) and [migration checklist](../../architecture-apply.md). Continue with [Invoice](../invoice/README.md).

## Execution order

- [x] **1. Capture representative estimates and exact output arrays, including discount keys, line order, totals and rejected combinations.** Trace the invoice caller.
- [x] **2. Move PricingContext, DiscountType, PromotionCode and the strategy interface together.** Agree on a public line-kind value with Invoice so Pricing never imports invoice persistence.
- [x] **3. Move Standard, Membership, Insurance and Promotion strategies.** Keep the existing selection order and apply each eligible discount to the remaining balance.
- [x] **4. Extract the public calculation operation.** Validate quantities, line amounts, overflow limits and tax basis points. Keep configuration reads, HTTP and SQL outside the calculation.
- [x] **5. Route the existing invoice caller through the public pricing operation.** Compare complete results against the original fixtures before moving invoice generation.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Invoice](../invoice/README.md).

## Code ownership

[Laravel](../../../../apps/laravel/src/Pricing/) and [Symfony](../../../../apps/symfony/src/Pricing/) publish CalculatePrice and the LineKind enum. WorkOrder uses LineKind when validating estimates.

| Location | Responsibility |
|---|---|
| Domain/Strategy | PricingStrategyInterface and the four existing strategies implement supports and calculate. |
| Domain | PricingEngine and PricingContext own selection, eligibility and integer arithmetic. Use the existing Money rules. |
| Application | CalculatePrice accepts validated estimate inputs and returns totals and line snapshots for Invoice. |

## Acceptance scenarios

See [Laravel PricingTest](../../../../apps/laravel/tests/PricingTest.php) and [Symfony PricingTest](../../../../apps/symfony/tests/PricingTest.php) for calculation fixtures. InvoiceTest covers persistence in both apps.

| ID | Exercise | Expected outcome |
|---|---|---|
| 04P-01 | Calculate mixed labor and part lines with quantities | Line totals reconcile to category totals and subtotal in integer cents. |
| 04P-02 | Exercise each strategy against the same context fixtures | Eligibility and discount amounts match the contract, including the standard zero discount. |
| 04P-03 | Combine membership, insurance and a valid promotion | Insurance excludes membership and promotion. Eligible membership precedes promotion on the reduced balance. |
| 04P-04 | Supply an unknown or incompatible promotion | The existing rejection reaches the caller without an invoice write. |
| 04P-05 | Test half-cent boundaries, zero tax and 10,000 basis points | Percentage rounding stays half-up and tax applies to the discounted balance. |
| 04P-06 | Pass empty estimates, unsupported kinds or amounts beyond Money limits | Reject invalid input without float conversion or partial results. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. Complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before verification. Use focused checks during the migration and run the full scripts once at feature completion from the repository root in Bash.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.
