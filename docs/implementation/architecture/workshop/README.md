# Workshop migration plan

**Planned · Step 4 of 9.** Follow [Booking](../booking/README.md) in the [migration order](../../architecture-apply.md#4-migrate-the-remaining-business-capabilities). Begin with phase 1 when this step is reached.

ProfileInput currently validates both resource types. WorkshopRepository uses flags to switch between customer and vehicle operations. Start with test_customer_and_vehicle_lifecycle. Preserve the API distinction between omitted fields and explicit values.

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/01-customer-vehicle.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/01-customer-vehicle.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. Move files and update namespaces, imports, registrations, class strings and fixtures together. Verify wiring before extracting behavior. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Run the checks below and record results for both apps before checking a phase. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [ ] **1. Map customer create, search, detail and patch, plus nested vehicle creation and listing and vehicle detail and patch.** Capture authorized roles and public response fields.
- [ ] **2. Move ProfileInput decoding into HTTP presentation.** Extract email and plate normalization and make, model and year validation. Preserve partial-update semantics.
- [ ] **3. Separate customer and vehicle writes.** Check owner existence and keep database uniqueness and foreign keys as the final guards against races.
- [ ] **4. Extract detail, search and owner-scoped lists.** Preserve ordering, filters, pagination and missing-resource responses.
- [ ] **5. Expose narrow ownership and mechanic profile lookups for consumers.** Keep scheduling overlap checks in Booking. Document any cross-module SQL still needed for consistent reads.
- [ ] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [ ] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Pricing](../pricing/README.md).

## Proposed code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/Workshop/` in each application. The names below are proposals. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Domain | Customer and vehicle rules normalize email and plate values and validate profile changes. |
| Application | CreateCustomer, UpdateCustomer, AddVehicleToCustomer, UpdateVehicle and profile queries own use cases. |
| Infrastructure/Persistence | WorkshopRepository implements focused reads and writes and maps constraint violations. |
| Presentation/Http | WorkshopController and ProfileInput distinguish create from patch and shape public fields. |

## Acceptance scenarios

Start with [Laravel WorkshopTest](../../../../apps/laravel/tests/WorkshopTest.php) and [Symfony WorkshopTest](../../../../apps/symfony/tests/WorkshopTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 01-01 | Create an invalid email and two equivalent emails with different case | Malformed input fails. Normalized uniqueness allows one customer. |
| 01-02 | Vary spaces, dots, hyphens and case in a plate | Equivalent plates collide after normalization, including concurrent inserts. |
| 01-03 | Create a vehicle for a missing customer or attempt reassignment | No orphan or unauthorized ownership change is persisted. |
| 01-04 | Patch one field and try unsupported fields | Omitted fields survive. Invalid input leaves the original profile intact. |
| 01-05 | Page searches and vehicle lists with tied sort values | Results are stable, scoped to the correct owner and free of internal fields. |
| 01-06 | Exercise profile lookups and the database owner deletion constraint in an isolated transaction | Consumers see the same ownership and mechanic state. Foreign keys preserve the existing deletion policy. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. From the repository root in Bash, run the baseline and repeat after each phase.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/01-customer-vehicle.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
