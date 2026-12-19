# Shared and bootstrap migration plan

**Complete · Step 9 of 9.** Both apps passed [foundation verification](../../../architecture/comparisons/00-foundation.md#foundation-migration). See the [migration checklist](../../architecture-apply.md#5-verification-and-completion) for the final review.

Review the remaining root classes after the business modules have moved. Shared may contain only semantics used identically across features. Framework bootstrap stays local to each app. Use the [database baseline](../../../architecture/database-baseline.md) when checking connection ownership.

## Instructions for contributors and AI agents

1. Read the [architecture context](../../../architecture/context.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/00-foundation.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. **Before lint, tests or framework commands**, complete the [wiring checklist](../../architecture-apply.md#before-running-checks) in both apps. Update namespaces, controllers, imports, tests, fixtures, providers, routes, service registrations and CLI callers together. Refresh affected Symfony caches after the move. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Record focused checks for each changed behavior in both apps. Run the full scripts once at feature completion. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [x] **1. Inventory remaining root classes, class strings, scripts, providers, routes and test fixtures.** List each consumer and decide whether a feature, Shared or framework bootstrap owns the behavior.
- [x] **2. Review Money with Pricing and Invoice.** Preserve integer cents, limits and percentage rounding. Keep it with its owner if the semantics differ. Review Pagination defaults and limits across query callers.
- [x] **3. Separate ApiError response formatting from domain rules and keep SqlState database-specific.** Verify the same exception-to-response mappings after every move.
- [x] **4. Review HealthController and HealthStatus.** Keep liveness independent of dependencies and verify PostgreSQL and Redis readiness. Preserve the Laravel facade and Symfony connection behavior.
- [x] **5. Audit ApiAction, Laravel bootstrap files, Symfony Kernel, routes, services and security configuration.** Exercise all shared scripts in both containers. Check root exceptions and evaluate dependency checks such as Deptrac.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Complete the [final architecture review](../../architecture-apply.md#5-verification-and-completion) and update the roadmap and ADR.

## Code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Keep bootstrap files in their framework locations. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Shared/Domain | Money and Input provide common value and validation rules. |
| Shared/Presentation | ApiError formats responses. HTTP parsers and WorkOrderQuery use limits in Shared/Application/Pagination. |
| Shared/Infrastructure | SqlState belongs with database adapters. Keep it out of business rules. |
| Bootstrap/Http | ApiAction maps routes to controllers. HealthController and HealthStatus handle public probes. |
| Framework bootstrap | Symfony keeps Kernel.php at the source root. Laravel registers module Infrastructure providers in bootstrap/providers.php. |

## Acceptance scenarios

Start with [Laravel HealthTest](../../../../apps/laravel/tests/HealthTest.php) and [Symfony HealthTest](../../../../apps/symfony/tests/HealthTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 00-01 | Probe liveness with and without external dependencies | The public endpoint returns the existing live response independently of readiness. |
| 00-02 | Probe readiness with healthy services and simulated database or Redis failure | Ready returns 200. Dependency failure returns 503 with the unavailable payload. |
| 00-03 | Compare malformed requests, forbidden actions and database conflicts | HTTP status and error payloads remain consistent without leaking database details. |
| 00-04 | Exercise pagination boundaries and money rounding through consumers | Default page size 20, maximum size 100 and existing integer arithmetic are preserved where applicable. |
| 00-05 | Boot each app and resolve routes, enum constraints, security and CLI dependencies | No obsolete names or missing bindings remain. |
| 00-06 | Inspect dependencies from Shared and the remaining root namespace | Shared imports no business features. Record each retained root class with its owner and rationale. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. Complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before verification. Use focused checks during the migration and run the full scripts once at feature completion from the repository root in Bash.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Exercise unavailable dependencies only in an isolated test environment. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/00-foundation.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
