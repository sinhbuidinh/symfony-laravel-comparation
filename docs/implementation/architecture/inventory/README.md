# Inventory migration plan

**Verified through Phase 8.** See the [Inventory results](../../../architecture/comparisons/05-inventory.md) for both frameworks and the [CSV snapshot comparison](../../../architecture/comparisons/08-import-export.md#stock-migration-follow-up) for the remaining timing uncertainty. [WorkOrder](../work-order/README.md) is next.

## How to execute this plan

For contributors and AI agents working on the [architecture checklist](../../architecture-apply.md), use the following sequence.

1. Read [Inventory requirements](../../../requirements/05-inventory.md), [module boundaries](../../../architecture/modules.md) and the [Inventory comparison](../../../architecture/comparisons/05-inventory.md). Check the current code and working tree before editing.
2. Start at the first unchecked phase. If one framework is already complete, verify its evidence and finish the other. Keep separate PHP implementations and use the same acceptance scenarios.
3. Within each phase, move files and update wiring first. Follow the [wiring checklist](../../architecture-apply.md#before-running-checks) before extracting rules or changing dependencies. Keep each intermediate change runnable. Preserve routes, permissions, payloads, errors, SQL semantics and framework versions.
4. Use focused checks for the current change. Record each framework's results in the Inventory comparison. Check a phase only when both implementations meet its exit criteria. If a check fails, isolate the failure and record the blocker and next action.
5. When resuming, use the recorded results to avoid repeating completed work. Report the last verified phase, remaining risks and next unchecked task. Keep behavior changes outside this migration and document any requirement gaps separately.

## Execution order

- [x] **1. Establish the baseline.** Record commit, runtime versions, fixture sizes and existing failures. Map routes, roles, inputs and responses to the scenarios below. Extend both InventoryTest suites where coverage is missing. Review the CSV timing variance using comparable database snapshots and isolated runs. Record the findings before adopting the same design for writes.
- [x] **2. Migrate spare parts.** Extract create and update operations from `InventoryRepository::save`. Separate request decoding from field validation. Keep initial balance creation atomic with the part insert. Verify SKU uniqueness, partial updates, activation, deactivation and invalid fields.
- [x] **3. Extract stock rules.** Move `StockOperation` to Domain and update route constraints in the same change. Replace calls to `WorkOrderWorkflow::number()` and `required()` with Inventory-owned validation that preserves accepted values and errors. Unit-test the movement table without a framework or database.
- [x] **4. Migrate stock commands.** Introduce typed inputs and application operations for receive, reserve, consume, release and return. Coordinate replay checks, domain decisions and transaction scope through narrow contracts. Keep existing locking and SQL active throughout extraction. Verify the full lifecycle and conflicting keys.
- [x] **5. Separate reads.** Extract balance and ledger queries. Preserve response fields, ordering, missing-part behavior and the available quantity calculation. Keep the locked balance read used by writes inside the transaction. Reconcile ledger totals against stored balances.
- [x] **6. Finish persistence and wiring.** Move remaining SQL and lock handling into Infrastructure. Verify adapter bindings, routes and permissions in both apps. Remove temporary bridges and the old root classes after all callers have moved. Check for stale references in tests, configuration and scripts.
- [x] **7. Verify concurrency and rollback.** Run the database scenarios below with independent PostgreSQL sessions. Verify persisted state after each success, rejection, conflict and rollback. Record reproducible commands and results for both frameworks.
- [x] **8. Close the module.** Rerun both suites, health contracts and CSV regression checks. Record final measurements and any remaining exceptions in both comparisons. Update the parent checklist only when the evidence supports completion. WorkOrder follows Inventory in the roadmap.

## Stock rules to preserve

Available stock equals quantity minus reserved units. Keep quantity and reserved units nonnegative, with reserved units no greater than quantity. Each successful new movement increments the balance version and appends one ledger entry.

| Operation | Quantity change | Reserved change | Reservation rule |
|---|---:|---:|---|
| Receive | + amount | 0 | No reservation required |
| Reserve | 0 | + amount | Require an active part, sufficient availability and a work order |
| Consume | − amount | − amount | Move remaining units to consumed units |
| Release | 0 | − remaining | Release all remaining units once. The caller supplies no quantity |
| Return | + amount | 0 | Reduce consumed units without reopening the reservation |

Every command requires an idempotency key of at most 255 bytes. Serialize attempts by key before checking for a replay, including when a key is reused for another part. A matching replay returns the original transaction. A conflicting command must fail without changing state.

## Where the code goes

The original root-level controller, repository and operation enum have been replaced in [Laravel](../../../../apps/laravel/src/Inventory/) and [Symfony](../../../../apps/symfony/src/Inventory/). Paths below are relative to each module.

| Destination | Responsibilities and classes |
|---|---|
| Domain/Enum | StockOperation alongside existing ImportBatchStatus and ImportRowStatus |
| Domain/Service | InventoryFields and SparePartFields for validation, StockMovementPolicy for stock rules and InventoryRowValidator for CSV |
| Application/SparePart | CreateSparePart and UpdateSparePart |
| Application/Stock | StockCommand and ChangeStock share one transaction protocol across all five operations |
| Application/Contract | SparePartRepositoryInterface, StockQueryInterface and StockRepositoryInterface for operations required by use cases |
| Infrastructure/Persistence | InventoryConnection, SparePartRepository, StockRepository and StockQuery alongside ImportBatchRepository |
| Presentation/Http | SparePartController and StockController alongside InventoryCsvController |

Leave the existing Application/Import, Application/Export and Infrastructure/Csv code in place. Keep HTTP parsing and response formatting in Presentation, orchestration in Application, business decisions in Domain and PDO, SQL and locks in Infrastructure.

### Wiring checks

- **Both apps** — Update `src/Bootstrap/Http/ApiAction.php`, namespace imports, tests and fixtures. Keep the five operation strings unchanged. Check unknown operations and role restrictions.
- **Laravel** — Update `bootstrap/app.php` where routes use `StockOperation::cases()`. Bind ports through `src/Inventory/Infrastructure/InventoryProvider.php` and verify provider registration.
- **Symfony** — Update the `StockOperation::PATTERN` reference in `config/routes.yaml` and the aliases and controller tags in `config/services.yaml`. Refresh compiled test and production caches when needed.

## Acceptance scenarios

Use [Laravel InventoryTest](../../../../apps/laravel/tests/InventoryTest.php) and [Symfony InventoryTest](../../../../apps/symfony/tests/InventoryTest.php) as starting points. These IDs track planned checks. Record actual test names and outcomes separately.

| ID | Exercise | Expected outcome |
|---|---|---|
| 05-01 | Create and patch parts, including duplicate SKUs, invalid fields and unauthorized requests | Valid creation adds exactly one balance. Rejected writes leave state unchanged |
| 05-02 | Run all five movements and reject inactive or insufficient reservations, excess consumption and excess returns | Stored quantities, reservations and ledger deltas match the movement table |
| 05-03 | Race two work orders for the last unit | Exactly one reservation succeeds and available stock reaches zero |
| 05-04 | Replay a command concurrently, then reuse its key with a different part or payload | Matching requests share one transaction. Conflicting reuse produces no further writes |
| 05-05 | Force failure after balance update and before ledger insertion | Balance, version, reservation and ledger roll back together |
| 05-06 | Release twice with the same key and then a new key | Replay returns the original result. A second release cannot restore availability again |
| 05-07 | Race return and consumption on the same reservation | Results match a valid serial order and all counters reconcile |
| 05-08 | Query balance and ledger after successful and rejected commands | Historical entries remain unchanged. Deltas, versions and final totals agree |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. Complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before verification. Use focused checks during the migration and run the full scripts once at feature completion from the repository root in Bash.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application tests to verify stock behavior. For CSV performance checks, follow the [benchmark instructions](../../../architecture/comparisons/08-import-export.md#measurements) on isolated development databases.

Add one row per framework and scenario to the [Inventory comparison](../../../architecture/comparisons/05-inventory.md). Include the phase, acceptance ID, revision, test or command, result and any remaining blocker. Link CSV measurements from the [CSV comparison](../../../architecture/comparisons/08-import-export.md).
