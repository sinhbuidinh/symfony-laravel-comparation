# Booking migration plan

**Planned · Step 3 of 9.** Follow [WorkOrder](../work-order/README.md) in the [migration order](../../architecture-apply.md#4-migrate-the-remaining-business-capabilities). Begin with phase 1 when this step is reached.

Booking exposes a mutable values array. BookingController coordinates changes and BookingRepository handles persistence, availability and history. Start with test_booking_lifecycle. Keep the existing PostgreSQL half-open time ranges, where adjacent slots can touch.

## Instructions for contributors and AI agents

1. Read the [requirements](../../../requirements/02-booking.md), [module rules](../../../architecture/modules.md) and [comparison](../../../architecture/comparisons/02-booking.md). Check the working tree and existing evidence before editing.
2. Resume at the first unchecked phase. Finish both frameworks before advancing. If one is complete, verify its evidence and work on the other. Keep PHP implementations separate.
3. Move files and update namespaces, imports, registrations, class strings and fixtures together. Verify wiring before extracting behavior. Preserve public contracts, permissions, database guarantees and framework versions. Record discrepancies with requirements separately.
4. Run the checks below and record results for both apps before checking a phase. On failure, isolate the change and leave the phase open with a reproducible next action.

## Execution order

- [ ] **1. Map create, detail, search, cancel, reschedule and mechanic availability.** Capture accepted timestamps, timezone conversions, filters and error responses.
- [ ] **2. Move BookingStatus and BookingAction.** Replace direct writes to Booking::$values with typed state, construction from persisted data and explicit cancel and reschedule methods.
- [ ] **3. Separate request decoding from interval, ownership and transition rules.** Preserve optional mechanic handling, actor attribution and reason validation.
- [ ] **4. Extract commands and availability queries.** Bind BookingRepositoryInterface and AvailabilityCheckerInterface to the existing adapter where appropriate. Keep transactional reads and writes on one connection.
- [ ] **5. Preserve row locks and database overlap protection.** Save the booking, before/after history and existing outbox messages atomically. Keep search and detail outside the write path.
- [ ] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [ ] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Workshop](../workshop/README.md).

## Proposed code ownership

Review the current [Laravel](../../../../apps/laravel/src/) and [Symfony](../../../../apps/symfony/src/) sources. Use `src/Booking/` in each application. The names below are proposals. Keep simple operations small and introduce contracts only where callers need isolation.

| Location | Responsibility |
|---|---|
| Domain | Booking owns active and cancelled state, interval validity and allowed changes. |
| Application | CreateBooking, CancelBooking, RescheduleBooking, CheckMechanicAvailability and read queries use explicit ports. |
| Infrastructure/Persistence | BookingRepository maps rows and timestamps, checks ranges and translates database conflicts. |
| Presentation/Http | BookingController decodes request fields and serializes the existing response shape. |

## Acceptance scenarios

Start with [Laravel WorkshopTest](../../../../apps/laravel/tests/WorkshopTest.php) and [Symfony WorkshopTest](../../../../apps/symfony/tests/WorkshopTest.php). These scenarios describe verification work. Record actual test names and outcomes in the comparison.

| ID | Exercise | Expected outcome |
|---|---|---|
| 02-01 | Create with an unrelated vehicle or invalid interval | Reject without saving a booking, history or event. |
| 02-02 | Compare adjacent slots, overlapping slots and different mechanics | Adjacent slots and different mechanics remain independent. Active overlaps conflict. |
| 02-03 | Cancel and attempt another change | Cancellation frees the slot and records the actor and reason. Invalid transitions leave history unchanged. |
| 02-04 | Race two creates or two reschedules into one slot | At most one conflicting active booking survives, even with a stale availability result. |
| 02-05 | Race cancellation with rescheduling | Final state and history agree with one valid serial order. |
| 02-06 | Fail between save and history insertion | No partial booking, history or outbox effect remains. |

## Verification and handoff

Follow the [quick start](../../../../README.md) if needed. From the repository root in Bash, run the baseline and repeat after each phase.

```sh
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

The contract script checks health. Use the application suites for feature behavior. Check Laravel route actions and provider bindings, Symfony routes and service registrations, and any affected CLI callers.

In the [comparison](../../../architecture/comparisons/02-booking.md), record the phase, scenario ID, framework, revision, fixture, command or test name and result. Include the last verified phase, blockers and next action for whoever resumes the work.
