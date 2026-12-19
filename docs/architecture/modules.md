# Business modules and dependency rules

[ADR-007](decisions/ADR-007-modular-monolith.md) defines the target. Root classes are reserved for the [framework bootstrap and health probes](comparisons/00-foundation.md#foundation-migration). Apply this guide to new work in both `apps/laravel/src/` and `apps/symfony/src/`. Keep each implementation independent.

## Ownership

| Module | Owns | Starting points |
|---|---|---|
| Identity | Staff accounts, authentication, roles and sessions | [RegisterUser, AuthenticateUser, GetCurrentUser, RevokeSession and StaffRole](comparisons/07-security.md) |
| Workshop | Customer, vehicle and mechanic profiles | WorkshopController, ProfileInput, WorkshopRepository |
| Booking | Reservations, availability and overlap rules | Booking, BookingStatus, BookingRepositoryInterface |
| WorkOrder | Assignment, repair transitions and history | WorkOrderWorkflow, WorkOrderRepository |
| Inventory | Parts, SKU rules, stock movements, CSV batches and reports | [ChangeStock, StockQuery and StockOperation](comparisons/05-inventory.md), [Inventory CSV use cases](comparisons/08-import-export.md) |
| Pricing | Price calculation, discount policies and strategy selection | CalculatePrice, PricingEngine, PricingContext, PricingStrategyInterface, LineKind |
| Invoice | Invoice lifecycle, lines and persisted totals | InvoiceRepository, InvoiceStatus |
| Notification | Outbox delivery, retry and worker processing | EventType, PublishMessage, ConsumeMessage, ProcessMessage, RunNotifications |
| Shared | Stable concepts with identical semantics across modules | Domain owns Money and Input, Application owns pagination limits, Presentation owns ApiError and Infrastructure owns SqlState |

Identity supplies the actor. The feature owning a resource defines its access rules, such as assigned-mechanic visibility in WorkOrder. Framework authorization adapters invoke those rules. Invoice consumes Pricing calculations. Producers record outbox entries atomically with business writes and Notification handles delivery.

Call another module through a published use case, query, value type or event. Avoid importing its controllers, concrete persistence classes or writing its tables directly. Document any necessary cross-module SQL, transaction ownership and consistency guarantees in the feature plan. Keep Shared small and free of feature dependencies.

## Placement and dependency direction

For example, `App\Inventory\Application\Import\ProcessInventoryChunk` maps to `src/Inventory/Application/Import/ProcessInventoryChunk.php` in each app.

| Directory under a module | Contains | May depend on |
|---|---|---|
| Domain/ | Entities, value objects, enums, invariants, domain services and domain-owned contracts | Plain PHP and stable domain types |
| Application/ | Use cases, input/output DTOs, queries and contracts for required I/O | Domain and published contracts |
| Infrastructure/ | SQL, ORM, files, broker clients, transaction implementations | Application and Domain contracts, frameworks and drivers |
| Presentation/ | HTTP, console and queue entry points, transport validation and response mapping | Application, transport framework and public types |

Framework bootstrapping wires concrete adapters to contracts. Presentation calls Application. Application invokes Domain and requests I/O through contracts. Infrastructure implements those contracts. Keep PDO, facades, requests and container lookups out of business rules. Put framework-specific registration where the framework expects it.

Create directories as responsibilities emerge. A health probe can stay at the framework boundary. A simple list can use a query with a projection. A state transition deserves an explicit use case and independently tested rules.

## Design and review

- **Single responsibility** — separate transport parsing, business decisions, orchestration and persistence when they change independently.
- **Open/closed and substitution** — extend variable behavior such as pricing through strategies. Test every implementation against the same contract, including errors and rounding.
- **Interface segregation and dependency inversion** — inject narrow dependencies through constructors. Put a contract beside its consumer. A domain repository can load and save an aggregate. An application port can stage a batch or stream a report. Avoid generic CRUD bases and interfaces for every class.
- **Lightweight DDD** — use the [glossary](../requirements/00-glossary.md). Entities protect transitions, value objects protect values and domain services express rules spanning objects. Keep workflow coordination in application services. Use DTOs when they clarify a boundary.
- **Consistency** — the use case defines the atomic operation. The adapter supplies transactions, locks and bulk SQL. Keep retries idempotent and preserve database constraints. Use events when delivery can be decoupled safely.

### Enums for statuses, actions and numeric codes

Both applications must use PHP enums for closed sets of business values, including statuses, actions, roles, operation types and numeric codes. Define each enum once per app in the owning module's `Domain/Enum/` directory.

- Use a string-backed or int-backed enum matching the existing API and database representation. Preserve the same values in Symfony and Laravel.
- Type properties, parameters and return values with the enum. Compare and match on cases such as `ImportBatchStatus::Completed` and `BookingAction::Cancel`. Avoid raw literals such as `'completed'`, `'cancel'` or an unexplained integer in business logic.
- Validate incoming values at the boundary and convert them with `tryFrom()` or `from()`. Handle unknown values explicitly. Use `->value` when binding SQL parameters or serializing scalar fields.
- Keep IDs, quantities, amounts, counts and measurements as typed numbers or value objects. Use named constants or configuration for fixed limits such as chunk size.

During review, check for duplicated string or numeric codes and verify that valid values round-trip and unknown codes are rejected in both apps.

## Migration sequence

Use the [implementation checklist](../implementation/architecture-apply.md) for the module order, framework wiring and verification steps.

1. Capture baseline tests and measurements. Pilot [Inventory CSV](../implementation/week-06-security-import-export.md) in both apps. Move namespaces separately from behavior changes. Update imports, route registrations, bindings, service discovery, CLI scripts and tests together.
2. Extract use cases and adapters behind the existing API. Verify bulk processing and resume before repeating the approach for WorkOrder writes and Booking transitions.
3. Move remaining features incrementally using the ownership table. Review shared dependencies and container wiring. Consider Deptrac once boundaries stabilize. Record any remaining violations explicitly.
4. Compare native framework alternatives separately. Preserve existing SQL during structural moves. Changing ORM, introducing CQRS, event sourcing or splitting deployments requires a separate decision.

For each slice follow the [roadmap checks](../implementation/README.md) and record evidence in the corresponding comparison.
