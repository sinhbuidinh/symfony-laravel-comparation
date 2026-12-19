# Invoice migration plan

**Planned · Step 6 of 9.** Follow [Pricing](../pricing/README.md) in the [migration order](../../architecture-apply.md#4-migrate-the-remaining-business-capabilities). Begin with phase 1 when this step is reached.

InvoiceRepository::write currently selects generation or voiding with a boolean. It locks the work order and related profile data and calls Pricing through CalculatePrice. Start with test_invoice_snapshot and test_invoice_error_responses. Record persistence evidence under Invoice in the shared comparison.

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/04-pricing-invoice.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/04-pricing-invoice.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. Move files and update namespaces, imports, registrations, class strings and fixtures together. Verify wiring before extracting behavior. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Run the checks below and record results for both apps before checking a phase. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [ ] **1. Map generation, detail and void routes.** Capture actor checks, response fields, conflicts and ordered invoice items. Verify the Pricing contract before changing persistence.
- [ ] **2. Move InvoiceStatus with its consumers. Keep using Pricing's public LineKind.** Separate actor, promotion and reason parsing from lifecycle rules. Replace borrowed WorkOrderWorkflow validation helpers without changing errors.
- [ ] **3. Extract GenerateInvoice.** Lock the work order, check unpaid status and collect a consistent estimate, customer, membership and insurance snapshot. Resolve INVOICE_TAX_BPS outside Domain and call Pricing once.
- [ ] **4. Extract VoidInvoice and GetInvoice.** Require an issued invoice and a reason for voiding. Read stored discounts and ordered lines without recalculation.
- [ ] **5. Keep header and items in one transaction.** Retain work-order locking, shared locks on profile data and duplicate protection. Document the consistency requirement for any remaining cross-module joins.
- [ ] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [ ] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Identity](../identity/README.md).

## Proposed code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/Invoice/` in each application. The names below are proposals. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Domain | InvoiceStatus and lifecycle rules guard issuance and voiding. |
| Application | GenerateInvoice, VoidInvoice and GetInvoice consume the public Pricing operation and snapshot data. |
| Infrastructure/Persistence | InvoiceRepository reads locked source data and persists invoice headers, audit fields and items. |
| Presentation/Http | InvoiceController parses inputs and maps results to the existing responses. |

## Acceptance scenarios

Start with [Laravel InvoiceTest](../../../../apps/laravel/tests/InvoiceTest.php) and [Symfony InvoiceTest](../../../../apps/symfony/tests/InvoiceTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 04I-01 | Generate from an unpaid order awaiting payment | Header, line snapshots, discounts and tax match the Pricing result. |
| 04I-02 | Issue for a paid order or an order in the wrong state | Reject without persisting an invoice. |
| 04I-03 | Race duplicate generation for one order | Database constraints and locking prevent duplicate active invoices. |
| 04I-04 | Fail an item insert after writing the header | The transaction leaves no partial invoice or lines. |
| 04I-05 | Change source data after issue and read again | Amounts, descriptions and quantities remain unchanged. |
| 04I-06 | Void with missing reason, valid reason, then repeat | Only the valid change records actor, reason and time. Issued line snapshots survive. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. From the repository root in Bash, run the baseline and repeat after each phase.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/04-pricing-invoice.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
