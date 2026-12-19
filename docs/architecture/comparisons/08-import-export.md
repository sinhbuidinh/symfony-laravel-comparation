# Inventory CSV comparison

[Requirement 08](../../requirements/08-import-export.md) · [Acceptance scenarios](../../implementation/week-06-security-import-export.md) · [Migration checklist](../../implementation/architecture-apply.md)

Baseline `eac2bfedae9afce73e43968c743b666ddf7d0682c87a9eab01fd5919abdcaa08` and the working tree on 2026-12-18 used PHP 8.4.28, Symfony 7.4.27, Laravel 13.46.0 and separate PostgreSQL 16 databases in the running Docker Compose stack. No dependency or schema changes were needed.

## Wiring and boundaries

| Concern | Symfony | Laravel |
|---|---|---|
| Feature code | [Inventory](../../../apps/symfony/src/Inventory/) | [Inventory](../../../apps/laravel/src/Inventory/) |
| Container | [Aliases and public CLI operations](../../../apps/symfony/config/services.yaml) | [Provider and scoped repository](../../../apps/laravel/src/Inventory/Infrastructure/InventoryProvider.php) |
| HTTP and database tests | [InventoryCsvTest](../../../apps/symfony/tests/InventoryCsvTest.php) | [InventoryCsvTest](../../../apps/laravel/tests/InventoryCsvTest.php) |
| Rules and retry tests | [InventoryImportTest](../../../apps/symfony/tests/InventoryImportTest.php) | [InventoryImportTest](../../../apps/laravel/tests/InventoryImportTest.php) |

Both applications have separate implementations. The HTTP controller delegates to UploadInventory, ProcessInventoryChunk, GetImportProgress and ExportInventory. The [CLI](../../../scripts/import.php) uses the [container bootstrap](../../../scripts/inventory-container.php) to resolve progress and processing against one repository, so the query counter includes the progress lookup. Refresh the Symfony prod and test caches after changing service registrations.

InventoryRowValidator trims fields and validates SKU length and active flags. CsvReader checks the header before opening the staging transaction and streams records into it. PostgreSQL still owns case conversion and duplicate detection so the database collation and unique indexes agree. Moving case conversion to PHP requires proving equivalent behavior for non-ASCII SKUs. Bulk inserts, row errors, balances and checkpoint updates stay in one SQL transaction per 500 rows. The repository holds one session lock across commits. A progress lookup can mark an abandoned worker interrupted.

## Verification

Run `sh scripts/test-symfony.sh`, `sh scripts/test-laravel.sh` and `sh scripts/contract-tests.sh` from the repository root. Baseline checks passed with 96.91% Symfony and 97.21% Laravel line coverage. After extraction both suites passed with 24 tests and 466 assertions each. Line coverage reached 97.33% in Symfony and 97.61% in Laravel. All four health checks passed. The contract script checks health. The PHP tests exercise CSV endpoints.

| Scenario | Evidence in both applications |
|---|---|
| 08-01 | InventoryCsvTest rejects invalid headers and empty files. An oversized record after 500 valid records leaves no staged rows. Manager and admin requests exercise validation. Receptionist upload and mechanic resume are forbidden. |
| 08-02 | The 505-row fixture yields 501 successful parts and four failures covering cross-chunk and existing duplicates, invalid fields and malformed CSV. InventoryImportTest exercises row rules without a framework. |
| 08-03 | InventoryCsvTest simulates abandoned ownership at zero and 500 rows, forces a failed write, then queues two CLI workers behind the same PostgreSQL lock. Both return identical final counts. InventoryImportTest checks zero HTTP retries and the three-retry CLI limit. |
| 08-04 | InventoryCsvTest checks the streamed HTTP response. The benchmark measures export separately after processing 100,000 parts. |

## Measurements

Run `docker compose exec -T symfony php /scripts/benchmark-csv.php` and repeat with `laravel` on isolated development databases. The [fixture generator](../../../scripts/benchmark-csv.php) writes 100,000 valid rows with a fresh 24-character hexadecimal prefix, sequence number, Belt and pc. Prefixes differ to isolate cleanup. It removes its batch, balances and parts on normal exit. The original run called the former InventoryCsv methods directly for upload and export.

CLI time excludes upload and startup. Import peak includes framework bootstrap. Export measures additional PHP memory after a peak reset, streaming to /dev/null. Every run recorded **605 queries, 100,000 successes, zero failures and zero retries**.

| Run | Seconds | Rows/s | Import peak MiB | Extra export bytes |
|---|---:|---:|---:|---:|
| Symfony baseline | 48.98 | 2,042 | 4 | 548,752 |
| Symfony modular | 33.56 | 2,980 | 6 | 567,120 |
| Laravel baseline | 33.75 | 2,963 | 18 | 548,752 |
| Laravel modular | 53.48 | 1,870 | 18 | 556,744 |
| Laravel modular, isolated repeat | 35.67 | 2,804 | 18 | 556,744 |

The first modular Laravel run overlapped with other verification. The isolated repeat still took 5.7% longer than baseline. The timing samples cannot separate host load and database state from code changes. Symfony now boots the kernel for CLI processing, adding 2 MiB to the observed peak. Export measurements now include resolving the export operation. Repeat alternating runs on equivalent database snapshots before drawing throughput conclusions or extending this design to stock changes.

## Stock migration follow-up

Compared the CLI from `eac2bfe` with the modular working tree on PHP 8.4.28 and PostgreSQL 16.16. Each pair ran serially with 100,000 valid rows. The committed CLI used the original InventoryCsv and corresponding enums loaded from the same revision. Both variants used the current upload fixture. Timings cover processing only. Every run returned 100,000 successes, 605 queries, zero failures and zero retries.

| Database preparation | Framework | Committed seconds | Modular seconds |
|---|---|---|---|
| Empty schema, committed first | Laravel | 17.05, 16.93 | 30.02, 28.63 |
| Empty schema, committed first | Symfony | 23.64, 17.88 | 36.99, 26.67 |
| Cloned staged batch, modular first | Laravel | 31.04, 31.18 | 32.38, 30.32 |
| Cloned staged batch, modular first | Symfony | 42.85, 29.75 | 31.61, 30.93 |

For the first two rows, restore a schema-only pg_dump into a fresh database before each upload. For the last two, stop the benchmark immediately after upload, run ANALYZE, then use createdb -T to clone that database for each CLI invocation with DB_DATABASE set to the clone. Run each variant twice in alternating order. The first Laravel clone run started around the previous benchmark's cleanup. Import peaks stayed at 18 MiB for Laravel and 4 versus 6 MiB for Symfony.

The large slowdown on freshly loaded schemas did not consistently recur on identical staged data. Laravel averaged 31.11 versus 31.35 seconds on clones. Symfony's committed times varied by over 13 seconds. These samples cannot establish a cause or throughput equivalence. Proceed with the stock extraction while retaining its existing SQL and locking. Capture query plans and repeat randomized trials before attributing the fresh-load difference to the module layout.

After stock integration both CSV suites passed as part of the [final application checks](05-inventory.md#final-verification). The 100,000-row measurements above precede the stock wiring change.

### Foundation smoke check

On the foundation working tree based on `dcf43dc`, each app ran `php /scripts/benchmark-csv.php` with DB_DATABASE pointing to a temporary schema-only copy of its database. Both completed 100,000 rows with 605 queries, zero retries and zero failures. Symfony took 27.19 seconds with 6 MiB import peak and 567,120 additional export bytes. Laravel took 32.20 seconds with 18 MiB import peak and 556,744 additional export bytes. Both temporary databases were dropped. The application suites ran concurrently, so these single samples verify execution only. The controlled performance follow-up above remains open.
