# Applying the modular architecture to Laravel and Symfony

**Status — module migration complete.** Both apps now use the [Inventory CSV module](../architecture/comparisons/08-import-export.md). [Inventory stock and ledger migration](../architecture/comparisons/05-inventory.md) is complete. [WorkOrder migration](../architecture/comparisons/03-work-order.md) is complete. [Booking migration](../architecture/comparisons/02-booking.md#verification) is complete. [Workshop migration](../architecture/comparisons/01-customer-vehicle.md#verification) is complete. [Pricing migration](../architecture/comparisons/04-pricing-invoice.md#verification) is complete. [Invoice migration](../architecture/comparisons/04-pricing-invoice.md#invoice) is complete. [Identity migration](../architecture/comparisons/07-security.md#verification) is complete. [Notification migration](../architecture/comparisons/06-notification.md#migration-evidence) is complete. [Shared and bootstrap verification](../architecture/comparisons/00-foundation.md#foundation-migration) is complete. This checklist implements [ADR-007](../architecture/decisions/ADR-007-modular-monolith.md) and the [module guide](../architecture/modules.md). Each checkbox covers both applications. Mark it complete when the corresponding comparison links to evidence for both. Track partial work by framework in that comparison.

The goal is to make business rules independently testable while preserving observable behavior. Keep existing URLs, HTTP methods, payloads, errors, permissions, database semantics, CLI output and delivery guarantees. Keep the current SQL and framework versions during the migration. Record newly discovered behavior gaps separately against the [requirements](../requirements/00-glossary.md).

## Before running checks

For every move, map the old class names to their destinations. **Move the files and update all callers in both apps before running lint, formatting, static analysis, tests or framework commands.** Finish the affected rows together, including test code and configuration.

| Surface | References to update |
|---|---|
| Both apps | Keep Composer's `App\` mapping to `src/`. Update controller references inside `ApiAction`, namespace imports, tests, fixtures and configuration references. Include fully qualified and escaped class strings in scripts and worker commands. |
| Laravel | Inspect `bootstrap/app.php` for route actions, middleware and enum constraints. Update `bootstrap/providers.php`, provider bindings and authentication configuration as needed. Resolve use cases through constructor injection. |
| Symfony | Update `config/routes.yaml` enum references, `config/services.yaml` service IDs, interface aliases, controller tags, security providers and voter registration. Check `config/packages/` and kernel wiring. |
| Shared CLI | Update [import.php](../../scripts/import.php), [create-admin.php](../../scripts/create-admin.php) and [notifications.php](../../scripts/notifications.php) as their dependencies move. Wire each script to resolve its entry point through the appropriate container. Keep arguments, exit codes and output compatible. |

1. Search application code, tests, configuration and scripts for old namespaces and class names. Fix stale references before booting either framework.
2. When Symfony service or route definitions change, refresh the affected compiled caches once after the batch. For both environments, run the following from the repository root.

   ```sh
   docker compose exec -T -e APP_ENV=test symfony php bin/console cache:clear
   docker compose exec -T -e APP_ENV=prod symfony php bin/console cache:clear
   ```

3. Resolve affected routes and bindings and exercise changed CLI entry points. Use the smallest relevant test for each behavior change. If it fails, fix the cause and rerun that check. Run the [full verification](#5-verification-and-completion) once per completed feature.

## 1. Establish the baseline

- [x] Record the commit, framework versions, fixture sizes and environment in the relevant [comparison](../architecture/comparison-scorecard.md). Reuse recorded results for the unchanged starting revision and environment. If none exist, capture a baseline on the untouched revision. Never run a baseline on a partial move.
- [ ] Map each entry point to a use case, rule owner, persistence boundary and acceptance scenario using the [requirement template](../requirements/TEMPLATE.md). Include scripts, workers and scheduled callers. Start with the [Week 6 mapping](week-06-security-import-export.md).
- [ ] Add characterization tests where existing tests do not exercise a contract. Capture successful and rejected requests, persisted changes, rollback, authorization and retry behavior as applicable. Test protected operations with the relevant roles.
- [x] Measure the same 100,000-row import in each app. Record processing time, rows per second, peak memory, query count, failures and retries. Capture export memory separately. Retain the input and command details for the comparison.

## 2. Repeat this sequence for each feature

Use small, independently testable commits. Complete each step in both apps before starting the next feature. Keep the PHP implementations separate.

1. **Move files first.** Under each application's `src/`, map `App\<Module>\<Layer>\...` to the matching directory. Move a mixed class into its feature temporarily if its final layer is unclear. Update namespaces, imports, class strings, test fixtures and framework registrations in the same commit. Follow the [wiring checklist](#before-running-checks) before changing behavior.
2. **Extract rules.** Place entities, value objects, enums and domain services in Domain. Move business decisions out of controllers and SQL repositories. Keep request decoding, status codes and response formatting in Presentation. Validate business invariants even when the caller is a CLI command.
3. **Extract use cases.** Let Application coordinate authorization inputs, domain calls, transaction scope and results. Use typed inputs and outputs at ambiguous boundaries. Keep simple reads as queries. Split services by operation when their responsibilities diverge.
4. **Isolate I/O.** Put SQL, connections, locks, filesystem and broker access in Infrastructure. Inject narrow contracts owned by the consumer where isolation is needed. Keep database constraints and bulk operations. Avoid generic CRUD wrappers and empty layers.
5. **Review dependencies.** Presentation calls Application. Application uses Domain and ports. Infrastructure implements ports. Keep framework types, PDO and service location out of Domain. Keep cross-module access behind published operations or value types. Document exceptions, their consistency guarantees and their intended removal.
6. **Verify and record.** Remove superseded entry points and temporary bridges once all consumers have moved. Run the full checks once and compare against the baseline. If a regression appears, isolate the failing extraction and restore the last verified behavior before continuing.

### Enum and SOLID review

- [ ] Inventory all closed business sets touched by the feature. Put string-backed or int-backed enums in the owning module's `Domain/Enum/`. Preserve exact stored values and API types. Type properties, arguments and return values with the enum.
- [ ] Parse boundary values explicitly, reject unknown codes using the existing error contract and test round trips. Compare enum cases inside business logic. Bind scalar values at SQL and serialization boundaries. Keep transport routing enums such as `ApiAction` in framework wiring.
- [ ] Keep IDs, counts, money and quantities typed appropriately. Name fixed limits. Review hard-coded strings and numbers in controllers, services, SQL bindings and fixtures without changing historical migrations.
- [ ] Check that parsing, orchestration, persistence and rules can change independently. Exercise interchangeable implementations with shared contract tests. Inject only the operations each caller needs.

## 3. Pilot Inventory CSV

Use [requirement 08](../requirements/08-import-export.md) and the [CSV API](../api/inventory-csv.md). Suggested destinations relative to both applications' `src/Inventory/` follow.

| Existing responsibility | Target |
|---|---|
| InventoryCsvController and CLI invocation | Presentation/Http/InventoryCsvController and a thin console entry point |
| Batch and row states, SKU normalization and row rules | Domain/Enum/ImportBatchStatus, Domain/Enum/ImportRowStatus and Domain/Service/InventoryRowValidator |
| Upload, processing, resume and progress | Application/Import/UploadInventory, ProcessInventoryChunk and GetImportProgress |
| Export coordination | Application/Export/ExportInventory |
| Staging, batch ownership, results and checkpoints | Application/Contract/ImportBatchRepositoryInterface implemented by Infrastructure/Persistence/ImportBatchRepository |
| CSV syntax and streaming output | Infrastructure/Csv/CsvReader and CsvWriter |

- [x] Replace direct construction in the import script before removing the existing facade. Preserve progress reporting, query and retry counters and the distinction between HTTP resume and continuous CLI processing.
- [x] Keep upload staging atomic. Preserve bounded parsing, header validation, malformed-row reporting and duplicate detection across chunks and existing parts.
- [x] Hold batch ownership on the same database session across chunk commits. Release it on all exits. Commit parts, row results and checkpoint together. Preserve retryable errors, limits and backoff. Test two competing workers and interruption before and after a commit.
- [ ] Verify streaming export and rerun the baseline measurements. Explain any regression in the [CSV comparison](../architecture/comparisons/08-import-export.md) before using this design elsewhere.

## 4. Migrate the remaining business capabilities

Work through the rows in order. Each row includes the sequence in section 2. Use the linked comparison to track completion.

| Done | Module and evidence | Implementation work | Verify |
|---|---|---|---|
| [x] | [Inventory](../architecture/comparisons/05-inventory.md) | Follow the [Inventory migration plan](architecture/inventory/README.md) for spare parts, stock operations, balances and ledger queries. | Concurrent movements, rejected changes and ledger consistency |
| [x] | [WorkOrder](../architecture/comparisons/03-work-order.md) | [Migration plan](architecture/work-order/README.md) · Extract write orchestration from WorkOrderRepository. Keep transitions in WorkOrderWorkflow, separate request parsing and preserve assignment checks, history and atomic side effects. | [Transition matrix](work-order-matrix.md), unauthorized actions, rollback and concurrent writes |
| [x] | [Booking](../architecture/comparisons/02-booking.md) | [Module](architecture/booking/README.md) · Immutable booking state, command and query services, repository and availability bindings. | Create, cancel, reschedule, invalid transitions and simultaneous overlapping requests |
| [x] | [Workshop](../architecture/comparisons/01-customer-vehicle.md) | [Module](architecture/workshop/README.md) · Customer and vehicle rules, profile commands, queries and transaction-scoped mechanic checks. | Validation, ownership, uniqueness and profile lookup contracts |
| [x] | [Pricing](../architecture/comparisons/04-pricing-invoice.md) | [Migration plan](architecture/pricing/README.md) · Group PricingContext, PricingEngine, discounts and strategies. Keep strategy selection explicit and calculation independent of HTTP and SQL. | Same strategy contract, precedence, rounding and identical totals |
| [x] | [Invoice](../architecture/comparisons/04-pricing-invoice.md#invoice) | [Migration plan](architecture/invoice/README.md) · Extract generation and voiding from InvoiceRepository. Consume Pricing through its public API. Keep InvoiceStatus and lifecycle rules together. Reuse Pricing's LineKind. | Persisted totals, duplicate generation, voiding and rollback |
| [x] | [Identity](../architecture/comparisons/07-security.md) | [Migration plan](architecture/identity/README.md) · Split Accounts into staff and session operations and persistence. Move StaffRole and authentication adapters. Review WorkshopPolicy and WorkshopVoter rule by rule with resource owners. | [Role matrix](../requirements/07-security.md), assigned-only visibility, revocation and admin creation |
| [x] | [Notification](../architecture/comparisons/06-notification.md) | [Migration plan](architecture/notification/README.md) · Separate NotificationCommand, worker orchestration and delivery adapters. Assign EventType and AuditAction to their contract owners. Preserve transactional outbox writes. | Duplicate delivery, retry, restart and failed transaction behavior |
| [x] | [Shared and bootstrap](../architecture/comparisons/00-foundation.md#foundation-migration) | [Migration plan](architecture/shared/README.md) · Review Money, Pagination, ApiError, SqlState, HealthController and HealthStatus. Share only identical semantics at the appropriate layer. Keep kernel, providers and route registration framework-specific. | Health probes, errors, pagination, container resolution and absence of feature dependencies in Shared |

## 5. Verification and completion

From the repository root in Bash, follow the [quick start](../../README.md) for initial setup. Start or rebuild containers only when needed. Run the three scripts in order at feature completion. They already include lint, formatting checks and static analysis in the application suites.

```sh
docker compose up --build --wait
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The app scripts run Composer validation, PHP linting, formatting checks, static analysis and PHPUnit with coverage. Supplement them with the [shared scenarios](../test-scenarios/README.md). Use plain PHP unit tests for invariants, controlled dependencies for orchestration and real PostgreSQL connections for transaction and concurrency checks. Record manual CLI, worker and performance checks separately.

- [x] Link each acceptance ID to test names, commands, commit and outcomes for both apps. Document intentional framework differences separately from the common architecture.
- [x] Review remaining root-level classes and old namespace references. Confirm every exception has an owner and rationale. Check that shared scripts still work against both containers.
- [x] Review dependency direction for every module. Evaluate Deptrac once boundaries stabilize and record whether to automate the checks. Keep the review checklist active either way.
- [x] Update [ADR-007](../architecture/decisions/ADR-007-modular-monolith.md), the [module guide](../architecture/modules.md) and the roadmap to reflect actual migration status. Keep deferred work explicit. Start framework-native experiments only after both baselines are verified.
