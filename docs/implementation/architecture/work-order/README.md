# WorkOrder migration plan

**Complete · Step 2 of 9.** See the [verification results](../../../architecture/comparisons/03-work-order.md#verification) for both apps. [Booking](../booking/README.md) is next.

The authenticated staff session determines the actor. See the [migration trace](../../../architecture/comparisons/03-work-order.md#migration-trace-at-485666d) for differences between the [transition matrix](../../work-order-matrix.md) and [role matrix](../../../requirements/07-security.md).

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/03-work-order.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/03-work-order.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. Move files and update namespaces, imports, registrations, class strings and fixtures together. Verify wiring before extracting behavior. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Run the checks below and record results for both apps before checking a phase. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [x] **1. Trace create, assignment, status change, detail, search and history through WorkOrderController.** Capture actor identity, version checks and each emitted event.
- [x] **2. Move WorkOrderStatus and WorkOrderWorkflow.** Separate decoding of actor, version, estimate and completed items from transition guards. Find external callers of number() and required() before moving those helpers.
- [x] **3. Extract creation and assignment.** Validate the vehicle and any linked active booking. Keep assignment history distinct from transition history and verify active mechanic requirements.
- [x] **4. Extract transitions.** Lock the order and recheck version, permission, assignment and payment evidence. Persist the new version, history and existing outbox records in one transaction.
- [x] **5. Separate detail, search and history queries.** Apply mechanic visibility before pagination and enforce it on direct reads. Update both policy and voter callers.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Booking](../booking/README.md).

## Code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/WorkOrder/` in each application. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Domain/Workflow and Domain/Enum | WorkOrderWorkflow and WorkOrderStatus own the allowed edges and guards. |
| Application | CreateWorkOrder, AssignMechanic, TransitionWorkOrder and scoped queries coordinate actors and versions. |
| Infrastructure/Persistence | WorkOrderRepository handles locks, SQL, history and outbox writes on one connection. |
| Presentation/Http | WorkOrderController maps requests, conflicts and forbidden responses. |

## Acceptance scenarios

Start with [Laravel WorkOrderTest](../../../../apps/laravel/tests/WorkOrderTest.php) and [Symfony WorkOrderTest](../../../../apps/symfony/tests/WorkOrderTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 03-01 | Create with a matching booking, then try a different vehicle | Only the valid order starts in DRAFT at version 1 with creation history. |
| 03-02 | Exercise every matrix edge and its missing guard | Only listed transitions succeed. Invalid changes leave version and history intact. |
| 03-03 | Assign and resume work with active and inactive mechanics | Assignment increments the version. An inactive mechanic cannot start or resume. |
| 03-04 | Compare mechanic list, detail, history and forged actor requests | Assigned-only visibility and approval permissions hold on every path. |
| 03-05 | Race two writes with the same version | One wins. The stale write returns a conflict without extra history. |
| 03-06 | Fail after updating state and before recording the event | State, history and outbox roll back together. Initial start and resume retain distinct event behavior. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. Complete the [wiring checklist](../../architecture-apply.md#before-running-checks) before verification. Use focused checks during the migration and run the full scripts once at feature completion from the repository root in Bash.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/03-work-order.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
