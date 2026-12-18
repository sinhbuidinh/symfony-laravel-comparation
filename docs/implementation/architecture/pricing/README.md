# Pricing migration plan

**Planned · Step 5 of 9.** Follow [Workshop](../workshop/README.md) in the [migration order](../../architecture-apply.md#4-migrate-the-remaining-business-capabilities). Begin with phase 1 when this step is reached.

PricingEngine calculates labor, parts, discounts and tax for InvoiceRepository. Start with test_pricing_limits and test_rounding_and_priority. Pricing and Invoice share one comparison. Record calculation evidence under Pricing.

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/04-pricing-invoice.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/04-pricing-invoice.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. Move files and update namespaces, imports, registrations, class strings and fixtures together. Verify wiring before extracting behavior. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Run the checks below and record results for both apps before checking a phase. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [ ] **1. Capture representative estimates and exact output arrays, including discount keys, line order, totals and rejected combinations.** Trace the invoice caller.
- [ ] **2. Move PricingContext, DiscountType, PromotionCode and the strategy interface together.** Agree on a public line-kind value with Invoice so Pricing never imports invoice persistence.
- [ ] **3. Move Standard, Membership, Insurance and Promotion strategies.** Keep the existing selection order and apply each eligible discount to the remaining balance.
- [ ] **4. Extract the public calculation operation.** Validate quantities, line amounts, overflow limits and tax basis points. Keep configuration reads, HTTP and SQL outside the calculation.
- [ ] **5. Route the existing invoice caller through the public pricing operation.** Compare complete results against the original fixtures before moving invoice generation.
- [ ] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [ ] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Invoice](../invoice/README.md).

## Proposed code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/Pricing/` in each application. The names below are proposals. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Domain/Strategy | PricingStrategyInterface and the four existing strategies implement supports and calculate. |
| Domain | PricingEngine and PricingContext own selection, eligibility and integer arithmetic. Use the existing Money rules. |
| Application | A public calculation operation accepts validated estimate inputs and returns totals and line snapshots for Invoice. |

## Acceptance scenarios

Start with [Laravel InvoiceTest](../../../../apps/laravel/tests/InvoiceTest.php) and [Symfony InvoiceTest](../../../../apps/symfony/tests/InvoiceTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 04P-01 | Calculate mixed labor and part lines with quantities | Line totals reconcile to category totals and subtotal in integer cents. |
| 04P-02 | Exercise each strategy against the same context fixtures | Eligibility and discount amounts match the contract, including the standard zero discount. |
| 04P-03 | Combine membership, insurance and a valid promotion | Insurance excludes membership and promotion. Eligible membership precedes promotion on the reduced balance. |
| 04P-04 | Supply an unknown or incompatible promotion | The existing rejection reaches the caller without an invoice write. |
| 04P-05 | Test half-cent boundaries, zero tax and 10,000 basis points | Percentage rounding stays half-up and tax applies to the discounted balance. |
| 04P-06 | Pass empty estimates, unsupported kinds or amounts beyond Money limits | Reject invalid input without float conversion or partial results. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. From the repository root in Bash, run the baseline and repeat after each phase.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/04-pricing-invoice.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
