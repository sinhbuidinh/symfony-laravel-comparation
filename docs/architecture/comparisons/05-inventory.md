# Inventory and concurrency

## Scope

[Requirement 05](../../requirements/05-inventory.md) covers parts, stock, reservations and ledger history. The baseline was `eac2bfe` plus the working-tree CSV migration. PHP 8.4.28, PostgreSQL 16.16, Laravel 13.46.0 and Symfony 7.4.27 ran in Compose. Each development database started with zero parts. The lifecycle creates one customer, one vehicle, two orders, two parts and eleven committed movements on the first part. The [CSV comparison](08-import-export.md#measurements) covers the separate 100,000-row runs.

## HTTP contract

All paths start at `/api/spare-parts`. Admin and manager can read and write. Receptionists can only read. Mechanics have no access. Authentication is required.

| Scenario | Method and suffix | Input | Success |
|---|---|---|---|
| 05-01 | POST collection, PATCH /{id} | sku, name, unit, optional boolean active. PATCH takes a nonempty subset | Part row, 201 or 200 |
| 05-02, 05-04 | POST /{id}/receive | quantity | Ledger row, 200 |
| 05-02, 05-03 | POST /{id}/reserve | quantity, work_order_id | Ledger row with reservation_id, 200 |
| 05-02, 05-05, 05-07 | POST /{id}/consume or /{id}/return | quantity, reservation_id | Ledger row, 200 |
| 05-06 | POST /{id}/release | reservation_id | Ledger row releasing the remainder, 200 |
| 05-08 | GET /{id}/balance or /{id}/ledger | No body | Balance including available and active, or rows ordered by version, 200 |

Every movement also takes a trimmed idempotency_key of up to 255 bytes. Validation and invalid references return 422, missing parts or reservations 404, duplicate SKU or stock conflicts 409 and denied roles 403.

## Verification

At baseline both test scripts and all four health probes passed. After expanding coverage, `docker compose exec -T laravel vendor/bin/phpunit tests/InventoryTest.php` and its Symfony equivalent passed with 89 assertions each. Run from the repository root against provisioned development databases. The race helper launches two PHP processes with separate PostgreSQL sessions, holds the balance row until both workers wait, then releases it. The rollback helper shadows the ledger with a session-local table that rejects inserts.

| Framework | Phase | ID | Revision | Test and result |
|---|---|---|---|---|
| Laravel | 1, 7–8 | 05-01 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. Part creation, balance, partial changes, invalid fields, duplicate SKU and permissions |
| Symfony | 1, 7–8 | 05-01 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. Part creation, balance, partial changes, invalid fields, duplicate SKU and permissions |
| Laravel | 1, 7–8 | 05-02 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. All movements, inactive part, insufficient stock and excess amounts |
| Symfony | 1, 7–8 | 05-02 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. All movements, inactive part, insufficient stock and excess amounts |
| Laravel | 1, 7–8 | 05-03 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. race, one winner for last unit |
| Symfony | 1, 7–8 | 05-03 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. race, one winner for last unit |
| Laravel | 1, 7–8 | 05-04 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. race, identical receives commit once, changed quantity and part rejected |
| Symfony | 1, 7–8 | 05-04 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. race, identical receives commit once, changed quantity and part rejected |
| Laravel | 1, 7–8 | 05-05 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. failLedgerInsert, consumption rolls back reservation and balance with no extra version |
| Symfony | 1, 7–8 | 05-05 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. failLedgerInsert, consumption rolls back reservation and balance with no extra version |
| Laravel | 1, 7–8 | 05-06 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. Release replay matches and fresh key conflicts |
| Symfony | 1, 7–8 | 05-06 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. Release replay matches and fresh key conflicts |
| Laravel | 1, 7–8 | 05-07 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. race, consume and return succeed with remaining 0 and consumed 1 |
| Symfony | 1, 7–8 | 05-07 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. race, consume and return succeed with remaining 0 and consumed 1 |
| Laravel | 1, 7–8 | 05-08 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. Initial history retained, version order and sums reconcile at 6 and 11 |
| Symfony | 1, 7–8 | 05-08 | eac2bfe + working tree | InventoryTest::test_stock_lifecycle passed. Initial history retained, version order and sums reconcile at 6 and 11 |

## Implementation

The [Laravel module](../../../apps/laravel/src/Inventory/) and [Symfony module](../../../apps/symfony/src/Inventory/) each own their PHP types. CreateSparePart and UpdateSparePart validate whitelisted fields before persistence. The part and initial balance share a transaction. A partial update is one SQL statement.

StockCommand validates the operation-specific fields. ChangeStock coordinates all five operations because their key lock, replay check, balance lock, reservation changes and ledger write share one transaction protocol. StockMovementPolicy checks eligibility and computes deltas. StockQueryInterface exposes the two read operations directly. Only the write repository locks balances.

| Concern | Laravel | Symfony |
|---|---|---|
| Wiring | [InventoryProvider](../../../apps/laravel/src/Inventory/Infrastructure/InventoryProvider.php) binds three ports and the container resolves controllers | [Service configuration](../../../apps/symfony/config/services.yaml) declares aliases, services and controller tags |
| Route constraints | [Bootstrap](../../../apps/laravel/bootstrap/app.php) uses enum cases | [Routes](../../../apps/symfony/config/routes.yaml) reference the enum pattern |
| Persistence | InventoryConnection takes the framework connection's PDO | InventoryConnection opens PDO with the app's database environment |
| Integration tests | [InventoryTest](../../../apps/laravel/tests/InventoryTest.php) boots the Laravel kernel | [InventoryTest](../../../apps/symfony/tests/InventoryTest.php) boots the Symfony test kernel |

Laravel needs fewer explicit service declarations. Symfony makes the dependency graph visible in one configuration file. Both depend on PostgreSQL advisory and row locks for correctness. The concurrency tests demonstrate the exercised schedules only.

## Final verification

Phases 2–6 were integrated together. Full scripts ran at baseline and after integration, with focused tests during extraction. Both StockMovementPolicyTest methods passed independently with 10 assertions per framework. Both migrated lifecycle tests passed with 89 assertions each. POST to `/api/spare-parts/1/unknown` returned 404 on both ports. Symfony test and prod caches were refreshed. No old root class references remain in apps or scripts.

| Command | Result |
|---|---|
| `sh scripts/test-symfony.sh` | Passed, 26 tests, 512 assertions, 979/1005 lines (97.41%) |
| `sh scripts/test-laravel.sh` | Passed, 26 tests, 512 assertions, 977/1000 lines (97.70%) |
| `sh scripts/contract-tests.sh` | Passed, live and ready on ports 8080 and 8081 |

Both suites included InventoryCsvTest and InventoryImportTest. [CSV timing variance](08-import-export.md#stock-migration-follow-up) remains a performance investigation.
