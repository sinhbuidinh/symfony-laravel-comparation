# Identity migration plan

**Planned · Step 7 of 9.** Follow [Invoice](../invoice/README.md) in the [migration order](../../architecture-apply.md#4-migrate-the-remaining-business-capabilities). Begin with phase 1 when this step is reached.

Accounts handles registration, login, session lookup, revocation and audit writes. Start with test_security and test_mechanic_registration_and_session_restrictions, then check [WorkOrder](../work-order/README.md) and [Inventory](../inventory/README.md) coverage. Preserve the [Week 6 acceptance IDs](../../week-06-security-import-export.md).

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/07-security.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/07-security.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. Move files and update namespaces, imports, registrations, class strings and fixtures together. Verify wiring before extracting behavior. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Run the checks below and record results for both apps before checking a phase. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [ ] **1. Map login, registration, current-user and logout routes plus [create-admin.**php](../../../../scripts/create-admin.php). Capture 401 and 403 behavior, role checks and audit outcomes for each path.
- [ ] **2. Move StaffRole and staff identity values.** Separate framework user interfaces from domain rules. Verify every API, fixture and CLI reference to role values.
- [ ] **3. Separate staff registration from authentication, session resolution and revocation.** Keep password hashing and token generation behind adapters. Preserve digest storage, expiry and active-mechanic checks.
- [ ] **4. Review WorkshopPolicy and WorkshopVoter decision by decision with resource owners.** Keep assigned-only query restrictions in WorkOrder. Verify that forged IDs cannot bypass authorization.
- [ ] **5. Wire Laravel AuthenticateStaff and AuthProvider and Symfony StaffProvider, firewall and voter registrations.** Resolve the administrator operation in both containers. Preserve email argument, password on standard input, output and exit status.
- [ ] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [ ] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Notification](../notification/README.md).

## Proposed code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/Identity/` in each application. The names below are proposals. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Domain | StaffRole and staff account invariants define valid identity data. |
| Application | RegisterUser, AuthenticateUser, GetCurrentUser and RevokeSession coordinate staff, session and audit operations. |
| Infrastructure | Staff and session repositories, password services and framework authentication adapters handle I/O. |
| Presentation | AuthController and the administrator CLI translate HTTP and console input without exposing secrets. |

## Acceptance scenarios

Start with [Laravel WorkshopTest](../../../../apps/laravel/tests/WorkshopTest.php) and [Symfony WorkshopTest](../../../../apps/symfony/tests/WorkshopTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 07-01 | Log in, resolve the current user, log out and replay the token | The revoked token can no longer access a protected route. |
| 07-02 | Query work orders as a mechanic with forged filters | List and detail expose assigned orders only. |
| 07-03 | Exercise the role matrix through direct requests | Unauthenticated, unauthorized and permitted calls follow their distinct contracts. |
| 07-04 | Register mechanic accounts with missing, inactive and valid profiles | Registration and session resolution follow the existing mechanic restrictions. |
| 07-05 | Try invalid credentials, expired sessions and malformed tokens | No protected data, password hashes or stored token digests leak. |
| 07-06 | Create an administrator via the CLI in isolated fixtures | Success and rejection preserve output and exit status. Verify intended audit records without logging the password. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. From the repository root in Bash, run the baseline and repeat after each phase.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/07-security.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
