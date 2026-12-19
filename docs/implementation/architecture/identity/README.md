# Identity migration

**Complete | Step 7 of 9.** See the [verification results](../../../architecture/comparisons/07-security.md#verification) and [migration checklist](../../architecture-apply.md). Continue with [Notification](../notification/README.md).

## Execution order

- [x] **1. Map login, registration, current-user and logout routes and the [administrator CLI](../../../../scripts/create-admin.php).** Capture 401 and 403 behavior, role checks and audit outcomes for each path.
- [x] **2. Move StaffRole and staff identity values.** Separate framework user interfaces from domain rules. Verify every API, fixture and CLI reference to role values.
- [x] **3. Separate staff registration from authentication, session resolution and revocation.** Keep password hashing and token generation behind adapters. Preserve digest storage, expiry and active-mechanic checks.
- [x] **4. Review WorkshopPolicy and WorkshopVoter decision by decision with resource owners.** Keep assigned-only query restrictions in WorkOrder. Verify that forged IDs cannot bypass authorization.
- [x] **5. Wire Laravel AuthenticateStaff and AuthProvider and Symfony StaffProvider, firewall and voter registrations.** Resolve the administrator operation in both containers. Preserve email argument, password on standard input, output and exit status.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Notification](../notification/README.md).

## Code ownership

[Laravel Identity](../../../../apps/laravel/src/Identity/) and [Symfony Identity](../../../../apps/symfony/src/Identity/) implement [requirement 07](../../../requirements/07-security.md) independently.

| Location | Responsibility |
|---|---|
| Domain | Registration validates account details. StaffIdentity exposes only the public profile. StaffRole defines supported roles. |
| Application | RegisterUser, AuthenticateUser, GetCurrentUser and RevokeSession use StaffStore, SessionStore and Credentials. |
| Infrastructure | IdentityRepository owns PostgreSQL access and audit writes. NativeCredentials handles passwords and token generation. Framework adapters wrap StaffIdentity. |
| Presentation | AuthController handles HTTP. StaffContext names the request attribute used by resource controllers. The [CLI](../../../../scripts/create-admin.php) resolves RegisterUser through each container. |

## Acceptance scenarios

The [comparison](../../../architecture/comparisons/07-security.md#verification) maps each scenario to its fixtures and tests. The first two IDs follow [Week 6](../../week-06-security-import-export.md).

| ID | Exercise | Expected outcome |
|---|---|---|
| 07-01 | Log in, resolve the current user, log out and replay the token | The revoked token can no longer access a protected route. |
| 07-02 | Query work orders as a mechanic with forged filters | List and detail expose assigned orders only. |
| 07-03 | Exercise the role matrix through direct requests | Unauthenticated, unauthorized and permitted calls follow their distinct contracts. |
| 07-04 | Register mechanic accounts with missing, inactive and valid profiles | Registration and session resolution follow the existing mechanic restrictions. |
| 07-05 | Try invalid credentials, expired sessions and malformed tokens | No protected data, password hashes or stored token digests leak. |
| 07-06 | Create an administrator via the CLI in isolated fixtures | Success and rejection preserve output and exit status. Verify intended audit records without logging the password. |

## Reproducing verification

Use the [quick start](../../../../README.md) to prepare the containers and databases. For further moves, complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before lint or tests. Clear affected Symfony caches once per batch. Use focused tests during extraction and run the full scripts once at feature completion.

```sh
docker compose exec -T -e APP_ENV=test symfony php bin/console cache:clear
docker compose exec -T -e APP_ENV=prod symfony php bin/console cache:clear
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script only checks health endpoints.
