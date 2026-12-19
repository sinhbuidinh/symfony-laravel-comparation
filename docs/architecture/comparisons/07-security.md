# Authentication and authorization

[Requirement 07](../../requirements/07-security.md) · [Identity plan](../../implementation/architecture/identity/README.md) · [Week 6](../../implementation/week-06-security-import-export.md)

Both applications implement the same staff session contract in independent modules. See [Symfony Identity](../../../apps/symfony/src/Identity/) and [Laravel Identity](../../../apps/laravel/src/Identity/).

## Entry points and audit behavior

| Entry point | Operation | Result and audit |
|---|---|---|
| POST /api/auth/login | AuthenticateUser | Public. Success returns a token and expiry with no-store and records login. Bad credentials return 401 and record login_failed with a subject when known. Malformed input returns 401 before lookup. |
| POST /api/auth/register | RegisterUser | Admin only. Returns 201 with the public profile. Registration and its audit entry commit together. Invalid accounts return 422. |
| GET /api/auth/me | GetCurrentUser through the guard or firewall | Returns the resolved profile. Missing, malformed, expired, revoked and inactive-mechanic sessions return 401. No audit write. |
| POST /api/auth/logout | RevokeSession | Deletes the presented session and records logout only for a deleted row. Replay returns 401. Other sessions remain usable. |
| [create-admin.php](../../../scripts/create-admin.php) | RegisterUser through each application container | Email argument and password on stdin. An exclusive table lock protects first-admin creation. Success writes the ID and exits 0. Validation failure writes to stderr and exits 1. Only success records register with a null actor. |

Protected requests without a valid user receive 401 with a Bearer challenge. A denied authenticated request receives 403 before the operation runs. Neither path writes an operation audit entry.

## Framework boundaries

| Concern | Symfony 7.4.27 | Laravel 13.46.0 |
|---|---|---|
| Authentication | [Stateless firewall](../../../apps/symfony/config/packages/security.yaml) delegates badge lookup and error responses to StaffProvider | [AuthProvider](../../../apps/laravel/src/Identity/Infrastructure/Security/AuthProvider.php) registers the request guard. AuthenticateStaff handles rejection. |
| Authorization | [WorkshopVoter](../../../apps/symfony/src/Identity/Infrastructure/Security/WorkshopVoter.php) delegates to WorkshopPolicy | Gate invokes [WorkshopPolicy](../../../apps/laravel/src/Identity/Infrastructure/Security/WorkshopPolicy.php) for the request |
| Wiring | [Explicit aliases and voter tag](../../../apps/symfony/config/services.yaml). RegisterUser is public for the CLI. | [Provider registration](../../../apps/laravel/bootstrap/providers.php) binds both stores to transient IdentityRepository instances and credentials to NativeCredentials. |

Registration validates account data in plain PHP. NativeCredentials handles password hashing, verification and random token generation. IdentityRepository implements StaffStore and SessionStore using the existing SQL. GetCurrentUser maps a resolved row to StaffIdentity. Both framework users wrap that value and expose its four-field profile. Session lookup checks the SHA-256 digest, database expiry and active mechanic status. Login and logout retain their existing separate audit statements.

### Access decisions

- Both policies reject unknown actions. Admin has all recognized actions. Manager has all except registration.
- Receptionists can use their session, customer and vehicle endpoints, booking and availability, invoice generation and viewing, stock balance and ledger, work order listing, creation, detail, history and assignment. WorkOrderAccess allows cancellation only.
- Mechanics can use their session and read their assigned orders. Detail, history and transitions require an assignment check. WorkOrderAccess restricts transition targets. WorkOrder queries apply the authenticated mechanic ID even with forged filters. Other actions are denied.
- The [Symfony](../../../apps/symfony/src/WorkOrder/Application/WorkOrderAccess.php) and [Laravel](../../../apps/laravel/src/WorkOrder/Application/WorkOrderAccess.php) rules remain with WorkOrder. Route mapping stays in the framework policies. The requirement matrix leaves some actions unspecified, including receptionist cancellation and invoice generation. Their existing behavior is preserved.

## Verification

Base revision `198b584` plus local migration changes. PHP 8.4.28, PostgreSQL 16, independent Docker Compose databases. Baseline line coverage was 97.42% for Symfony and 97.69% for Laravel.

| Phases | Scenario | Fixture and test in both apps | Result |
|---|---|---|---|
| 1–3, 6 | 07-01 | WorkshopTest::test_security checks the public response, stored digest, audit sequence and replay | PASS |
| 4, 6 | 07-02 | WorkOrderTest::test_work_order_workflow uses an assigned order, another order, forged filters and direct detail, history and transition requests | PASS |
| 4–6 | 07-03 | WorkshopTest::test_security, WorkOrderTest::test_work_order_workflow, InventoryTest::test_stock_lifecycle and InventoryCsvTest::test_csv exercise direct role checks | PASS |
| 2–3, 6 | 07-04 | IdentityTest::test_registration_rules and WorkshopTest::test_mechanic_registration_and_session_restrictions cover invalid IDs, inactive and active profiles, duplicate registration and deactivation | PASS |
| 3, 5–6 | 07-05 | WorkshopTest::test_security covers malformed tokens, incorrect passwords, expiry and response keys | PASS |
| 5–6 | 07-06 | IdentityTest::test_create_admin_cli creates a private schema with copies of the staff and audit tables. It checks stdout, stderr, status, hash verification and one audit record across two attempts. | PASS |

Test sources for [Symfony](../../../apps/symfony/tests/) and [Laravel](../../../apps/laravel/tests/). After moving classes, clear Symfony's test and prod caches. The old compiled test container referenced the former StaffProvider. Symfony's `debug:router` and `debug:container --tag=security.voter` confirmed the routes and voter. Artisan `route:list` could not infer the application namespace. Inspecting the bootstrapped Laravel router and resolving the stores, credentials and RegisterUser confirmed the four controller actions and bindings.

The initial Laravel scoped repository retained PDO connections across repeated application boots. PostgreSQL rejected inventory workers at its client limit. Transient store bindings release the guard's repository after resolution. The inventory race test and database limits remain unchanged.

The full scripts ran before migration and after extraction. Both apps also passed WorkshopTest::test_security immediately after the namespace move. Phases 3–5 were verified together with the application suites. Phase 7 included a stale namespace search across apps and scripts and a check of the migration links.

| Final command | Result |
|---|---|
| `sh scripts/test-symfony.sh` | 40 tests, 629 assertions, 97.48% line coverage |
| `sh scripts/test-laravel.sh` | 40 tests, 629 assertions, 97.75% line coverage |
| `sh scripts/contract-tests.sh` | Live and ready returned the expected HTTP 200 payloads in both apps |

Phase 7 complete. No outstanding Identity blockers. Continue with [Notification](../../implementation/architecture/notification/README.md).
