# Workshop migration

**Complete | Step 4 of 9.** See [verification and transaction boundaries](../../../architecture/comparisons/01-customer-vehicle.md) and the [migration checklist](../../architecture-apply.md).

## Execution order

- [x] **1. Map customer create, search, detail and patch, plus nested vehicle creation and listing and vehicle detail and patch.** Capture authorized roles and public response fields.
- [x] **2. Move ProfileInput decoding into HTTP presentation.** Extract email and plate normalization and make, model and year validation. Preserve partial-update semantics.
- [x] **3. Separate customer and vehicle writes.** Check owner existence and keep database uniqueness and foreign keys as the final guards against races.
- [x] **4. Extract detail, search and owner-scoped lists.** Preserve ordering, filters, pagination and missing-resource responses.
- [x] **5. Expose narrow ownership and mechanic profile lookups for consumers.** Keep scheduling overlap checks in Booking. Document any cross-module SQL still needed for consistent reads.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Pricing](../pricing/README.md).

## Code ownership

Each application has an independent implementation under `src/Workshop/`.

| Location | Responsibility |
|---|---|
| Domain | ProfileRules normalize email and plate values and validate profile changes. |
| Application | ProfileCommands validates writes. WorkshopRepositoryInterface exposes separate customer and vehicle reads and writes. ProfileConflict reports duplicate profiles. |
| Infrastructure/Persistence | WorkshopRepository implements focused reads and writes and maps constraint violations. ProfileLookup checks ownership and mechanic activity on the caller's connection. |
| Presentation/Http | WorkshopController and ProfileInput distinguish create from patch and shape public fields. |

## Acceptance scenarios

Both applications cover these scenarios in WorkshopTest.

| ID | Exercise | Expected outcome |
|---|---|---|
| 01-01 | Create an invalid email and two equivalent emails with different case | Malformed input fails. Normalized uniqueness allows one customer. |
| 01-02 | Vary spaces, dots, hyphens and case in a plate | Equivalent plates collide after normalization, including concurrent inserts. |
| 01-03 | Create a vehicle for a missing customer or attempt reassignment | No orphan or unauthorized ownership change is persisted. |
| 01-04 | Patch one field and try unsupported fields | Omitted fields survive. Invalid input leaves the original profile intact. |
| 01-05 | Page searches and vehicle lists with tied sort values | Results are stable, scoped to the correct owner and free of internal fields. |
| 01-06 | Exercise profile lookups and the database owner deletion constraint in an isolated transaction | Consumers see the same ownership and mechanic state. Foreign keys preserve the existing deletion policy. |

## Verification and handoff

When reusing containers from before the namespace change, rebuild both Symfony caches before testing.

```sh
docker compose exec -T symfony php bin/console cache:clear
docker compose exec -T -e APP_ENV=test symfony php bin/console cache:clear
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```
