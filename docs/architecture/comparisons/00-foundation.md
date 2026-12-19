# Week 0 foundation

Both apps use a hand-written minimal HTTP bootstrap, PHP 8.4.28 and Composer lockfiles. The first local Docker Desktop run on 2026-12-15 produced these observations.

| Observation | Symfony 7.4.26 | Laravel 13.46.0 |
| --- | --- | --- |
| Composer install start to PHP server start | 8.4 s | 13.6 s |
| Generated files | Composer vendor volume and compiled container in var/cache/prod | Composer vendor volume and package manifests in bootstrap/cache |
| Environment | Controller reads Compose variables with getenv | config/database.php reads env values for the database and Redis managers |
| Dependency injection | Kernel compiles the registered controller service with controller argument support | Router resolves the controller through the application container. Facades resolve the database and Redis services |
| Local changes | Rebuild compiled cache after editing routes or services | Routes in bootstrap/app.php load on each request |

Timings come from the “Installing dependencies” and “Development Server” entries in `docker compose logs -t symfony laravel`. They include package downloads, exclude image builds and first requests, and come from one run with empty vendor volumes. Network conditions affect both results.

Both test scripts use PHPUnit against the running HTTP server and a separate PDO query for the expected PostgreSQL database and user. Each suite passed three tests. PHPStan level 5 and Pint passed for both. The shared contract script verified HTTP 200 on both endpoints, then 200 for live and 503 for ready with Redis stopped and again with both databases stopped after Redis recovered.

The local PHP server runs one request at a time. These checks cover dependency failures and recovery. Throughput and concurrent probes require a separate setup.

## Foundation migration

Both apps, 2026-12-19, working tree based on `dcf43dc`. Each app owns its PHP classes and uses its own PostgreSQL database and user. The [plan](../../implementation/architecture/shared/README.md) tracks the seven phases.

### Ownership review (phases 1–5)

| Previous name | Destination under App | Consumers and contract |
|---|---|---|
| Money | Shared\Domain\Money | Pricing context, engine and strategies calculate integer cents with half-up rounding over 10,000 basis points. Invoice generation caps tax at 10,000. WorkOrder repair lines enforce the same 900,000,000,000,000-cent ceiling. |
| Shared\Input | Shared\Domain\Input | WorkOrder and Invoice controllers, WorkOrder commands, access, queries and workflow, Invoice generation and voiding, and Identity's workshop policy use the same positive integer or trimmed nonempty string rules. |
| Pagination | Shared\Application\Pagination | WorkOrderQuery needs the limits inside Application. BookingController and Workshop ProfileInput reuse the constants. Each parser retains its own validation and error messages. |
| ApiError | Shared\Presentation\ApiError | Booking, Identity, Inventory, Invoice, WorkOrder and Workshop HTTP adapters map validation, missing records, authentication, permissions and conflicts to 422, 404, 401, 403 and 409. Symfony StaffProvider and Laravel AuthenticateStaff retain their authentication responses. |
| SqlState | Shared\Infrastructure\SqlState | Booking and Workshop repositories translate PostgreSQL failures. InventoryHttp, InvoiceController and WorkOrderController still translate specific database exceptions at the HTTP boundary. No business rule imports SQL codes. |

Pricing, Inventory, Invoice and Workshop tests follow the new imports. Composer still maps App to src. No aliases or changes to routes, service IDs, fixtures, security configuration or CLI class strings were necessary.

Only Symfony keeps a class at the source root, its framework entry point `Kernel.php`. Both apps group route actions and health probes under `Bootstrap/Http`. Laravel providers live in the Infrastructure layer of the module they configure.

- Both routers use ApiAction to name controller methods with Symfony's `::` or Laravel's `@`. HealthController and HealthStatus own public probes. Live needs no connection. Ready runs SELECT 1 and PING via Symfony's separate PDO and Predis clients or Laravel's DB and Redis facades.
- Symfony Kernel loads framework configuration, service aliases, routes and security. Laravel's BookingProvider, InventoryProvider, InvoiceProvider, NotificationProvider, WorkOrderProvider and WorkshopProvider bind their respective modules in bootstrap/providers.php. Identity's AuthProvider stays in Identity.

### Verification (phases 4–7)

Symfony prod and test caches were cleared with `php bin/console cache:clear` using APP_ENV for each environment. In each container, `vendor/bin/phpunit tests --filter 'HealthTest|test_pagination_limits|PricingTest'` passed 13 tests and 51 assertions.

| ID | Fixture and check in each app |
|---|---|
| 00-01 | HealthTest::test_liveness and test_liveness_without_dependencies return 200 live with normal hosts and both hosts set to loopback in isolated processes. |
| 00-02 | HealthTest::test_readiness, test_database_identity, test_readiness_when_database_is_unavailable and test_readiness_when_redis_is_unavailable verify real connections, 200 ready and each 503 unavailable response separately. |
| 00-03 | InvoiceTest::test_invoice_error_responses and test_invoice_order_guards_and_duplicate_race, WorkshopTest::test_security and WorkOrderTest::test_invalid_work_orders exercise malformed inputs, authorization and PostgreSQL conflicts. |
| 00-04 | WorkshopTest::test_pagination_limits checks default 20, maximum page 2147483647, size 100 and rejection of 101. PricingTest::test_pricing_limits and test_rounding_and_priority exercise cents and rounding. |
| 00-05 | All 31 ApiAction cases per app matched route registrations and public controller methods. WorkshopTest::test_booking_lifecycle and WorkOrderTest::test_transition_matrix exercise routing and security. In both containers, running PHP under /scripts with create-admin.php and invalid credentials or import.php without a batch returned the expected validation error and exit 1. notifications.php failed exited 0. |
| 00-06 | Reviewed src roots and searched both apps and scripts for old class names. Shared imports only InvalidArgumentException and JsonResponse. Domain and Application have no imports from Infrastructure or Presentation. |

Keep manual dependency review for now. Deptrac could enforce layer direction, but would need explicit allowances for security response handlers, HTTP database error mapping and the notification console's EmailProvider. Review those adapters before introducing a CI rule. Check cross-module SQL and session ownership separately because class imports cannot establish either guarantee.

### Final results

All six scenarios passed in both apps. Running `sh scripts/test-symfony.sh` then `sh scripts/test-laravel.sh` passed Composer validation, lint, Pint, PHPStan and 44 tests with 642 assertions per app. Line coverage was 93.39% for Symfony and 93.66% for Laravel. `sh scripts/contract-tests.sh` passed all four live and ready HTTP checks.

Both [CSV benchmark runs](08-import-export.md#foundation-smoke-check) completed. Phase 7 is verified with no foundation blockers. Keep the separate CSV performance investigation open and review dependency exceptions when changing the adapters.
