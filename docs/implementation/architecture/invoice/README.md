# Invoice migration

**Complete | Step 6 of 9.** See the [verification results](../../../architecture/comparisons/04-pricing-invoice.md#invoice) and [migration checklist](../../architecture-apply.md). Continue with [Identity](../identity/README.md).

## Execution order

- [x] **1. Map generation, detail and void routes.** Capture actor checks, response fields, conflicts and ordered invoice items. Verify the Pricing contract before changing persistence.
- [x] **2. Move InvoiceStatus with its consumers. Keep using Pricing's public LineKind.** Separate actor, promotion and reason parsing from lifecycle rules. Replace borrowed WorkOrderWorkflow validation helpers without changing errors.
- [x] **3. Extract GenerateInvoice.** Lock the work order, check unpaid status and collect a consistent estimate, customer, membership and insurance snapshot. Resolve INVOICE_TAX_BPS outside Domain and call Pricing once.
- [x] **4. Extract VoidInvoice and GetInvoice.** Require an issued invoice and a reason for voiding. Read stored discounts and ordered lines without recalculation.
- [x] **5. Keep header and items in one transaction.** Retain work-order locking, shared locks on profile data and duplicate protection. Document the consistency requirement for any remaining cross-module joins.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Identity](../identity/README.md).

## Code ownership

Each application owns its [Laravel](../../../../apps/laravel/src/Invoice/) or [Symfony](../../../../apps/symfony/src/Invoice/) implementation.

| Location | Responsibility |
|---|---|
| Domain | InvoiceStatus and lifecycle rules guard issuance and voiding. |
| Application | GenerateInvoice, VoidInvoice and GetInvoice consume the public Pricing operation and snapshot data. |
| Infrastructure/Persistence | InvoiceRepository reads locked source data and persists invoice headers, audit fields and items. |
| Presentation/Http | InvoiceController parses inputs and maps results to the existing responses. |

## Transaction boundary

InvoiceStore runs each write on one connection. InvoiceRepository locks the WorkOrder row for update before checking payment and holds shared locks on the Workshop vehicle and customer until commit. The join keeps ownership and membership consistent with the estimate and insurance used for Pricing. Independent reads on separate connections would release those guarantees. Invoice only reads the other modules' tables.

The unique work order key prevents a second invoice even after voiding. A conditional update checks issued status again because another transaction may have voided the invoice while this request waited for the order lock.

## Acceptance scenarios

Start with [Laravel InvoiceTest](../../../../apps/laravel/tests/InvoiceTest.php) and [Symfony InvoiceTest](../../../../apps/symfony/tests/InvoiceTest.php).

| ID | Exercise | Expected outcome |
|---|---|---|
| 04I-01 | Generate from an unpaid order awaiting payment | Header, line snapshots, discounts and tax match the Pricing result. |
| 04I-02 | Issue for a paid order or an order in the wrong state | Reject without persisting an invoice. |
| 04I-03 | Race duplicate generation for one order | Database constraints and locking prevent duplicate active invoices. |
| 04I-04 | Fail an item insert after writing the header | The transaction leaves no partial invoice or lines. |
| 04I-05 | Change source data after issue and read again | Amounts, descriptions and quantities remain unchanged. |
| 04I-06 | Void with missing reason, valid reason, then repeat | Only the valid change records actor, reason and time. Issued line snapshots survive. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. Complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before verification. Use focused checks during the migration and run the full scripts once at feature completion from the repository root in Bash.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.
