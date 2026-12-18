# Comparison — Work Order & Workflow

## Scope

[Requirement 03](../../requirements/03-work-order.md) and the [migration plan](../../implementation/architecture/work-order/README.md) cover the [Symfony module](../../../apps/symfony/src/WorkOrder/) and [Laravel module](../../../apps/laravel/src/WorkOrder/). The working tree is based on 485666d. The checks use Symfony FrameworkBundle 7.4.27, Laravel 13.46.0, PHP 8.4.28 and separate PostgreSQL 16 databases.

## Framework integration

| Concern | Symfony | Laravel |
|---|---|---|
| HTTP | ApiAction resolves the controller service through the routes | ApiAction supplies the controller action to the router |
| Authorization | WorkshopVoter delegates to WorkshopPolicy | Gate resolves WorkshopPolicy |
| Persistence | services.yaml aliases WorkOrderStore to the PDO adapter | WorkOrderProvider binds WorkOrderStore to the adapter using Laravel's connection |
| Verification | debug:router and debug:container show the routes and store consumers | Boot the console kernel and inspect the router and resolved store. Artisan route:list fails to infer the application namespace in this layout |

Both implementations use independent PHP classes. The workflow and repair rules run without a kernel. CreateWorkOrder, AssignMechanic and TransitionWorkOrder define transaction boundaries. WorkOrderQuery validates filters, limits and direct read scope. The policy checks the action first. TransitionWorkOrder rechecks the authenticated role and current assignment after locking the row. Loading the row before validating the version preserves 404 for unknown orders.

## Migration trace at 485666d

Both apps route through ApiAction and WorkOrderController. Laravel uses Gate and WorkshopPolicy. Symfony uses WorkshopVoter and WorkshopPolicy. The staff session supplies the actor. The old transition matrix predates security. Its body actor_id and work_order_approvers credential are obsolete. WorkOrderTest sends an unrelated actor ID and expects staff IDs in history. Managers and admins can approve. Receptionists can cancel and assign. Assigned mechanics can also mark paid work completed, an action not explicitly covered by the role matrix.

| Path | Existing behavior in both apps |
|---|---|
| Create | Vehicle FK, optional matching active booking under a share lock, DRAFT v1, creator, history and WorkOrderCreated |
| Assign | Lock order, compare version, require unassigned cancellable order and active mechanic, increment version and store assigned_by without history or event |
| Transition | Lock and compare version, check edge and required fields, verify active mechanic on start/resume and payment without void invoice on completion. Increment version and append history. Only submission, approval, initial start and completion emit WorkOrderSubmittedForApproval, WorkOrderApproved, WorkOrderStarted and WorkOrderCompleted respectively |
| Search | Mechanic scope precedes filtering and pagination |
| Detail and history | Policy checks assignment before repository lookup. History includes creation and sorts by version |

WorkOrder owns the transaction. Booking and mechanic share locks, the vehicle FK, billing evidence and the outbox insert use the same PostgreSQL connection. Invoice also calls number() and required(). The policy and controllers use number().

## Verification

Use [Symfony WorkOrderTest](../../../apps/symfony/tests/WorkOrderTest.php) and [Laravel WorkOrderTest](../../../apps/laravel/tests/WorkOrderTest.php). Each uses StaffFixture and its own HTTP kernel.

| Scenario | Test and fixture | Expected observation |
|---|---|---|
| 03-01 | test_booking_concurrency_and_atomic_outbox, one customer, two vehicles and one booking | Only the matching active booking succeeds. Creation starts at version 1 |
| 03-02 | test_transition_matrix, test_missing_transition_guards, test_invalid_work_orders | All 100 status pairs, missing fields and invalid references exercise the workflow and HTTP errors |
| 03-03 | test_work_order_workflow, one mechanic toggled inactive | Assignment consumes version 5 without transition history. Inactive assignment, start and resume fail |
| 03-04 | test_work_order_workflow, four staff roles and an unassigned order | Mechanic scope holds for search, detail, history and transitions. Forged actor IDs cannot grant approval |
| 03-05 | test_booking_concurrency_and_atomic_outbox, two child kernels blocked by a third PostgreSQL session | One inspection succeeds and one returns 409. History has versions 1 and 2 |
| 03-06 | test_booking_concurrency_and_atomic_outbox and test_work_order_workflow | A session-local outbox check constraint fails after history insertion. State and history roll back. Only version 6 emits WorkOrderStarted |

Run from the root in Bash. The console reads APP_ENV when constructing the kernel. Clear both Symfony caches after changing service definitions. A stale test container initially returned HTTP 500.

```sh
docker compose exec -T symfony php bin/console cache:clear
docker compose exec -T -e APP_ENV=test symfony php bin/console cache:clear
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

| Checkpoint | Symfony | Laravel |
|---|---|---|
| Phase 1 baseline | Passed, 97.41% line coverage | Passed, 97.70% line coverage |
| Phase 2 domain move | Passed, 97.41% | Passed, 97.70% |
| Phases 3–5 combined HTTP verification | 3 tests, 176 assertions passed | 3 tests, 176 assertions passed |
| Phase 6 PostgreSQL additions | 4 tests, 197 assertions passed | 4 tests, 197 assertions passed |
| Phase 7 final full suites | 28 tests, 545 assertions, 97.42% line coverage | 28 tests, 545 assertions, 97.70% line coverage |

All six scenarios passed in both apps. Composer validation, lint, formatting, PHPStan and both health endpoints passed. The full checks covered the combined changes for phases 3–5. No old class references remain in the applications or scripts. Phase 7 is verified. Continue with [Booking](../../implementation/architecture/booking/README.md).

## Remaining dependencies

The adapters still read Booking, Workshop and Invoice tables and insert outbox rows. Future published operations must preserve the same transaction and locks before replacing this SQL. Invoice imports the WorkOrder status enum. Both modules now use Shared/Input for positive integers and required strings. No WorkOrder-specific CLI entry point was found.
