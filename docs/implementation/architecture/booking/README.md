# Booking migration plan

**Complete · Step 3 of 9.** See [verification](../../../architecture/comparisons/02-booking.md#verification) for both applications.

## Execution order

- [x] **1. Map create, detail, search, cancel, reschedule and mechanic availability.** Capture accepted timestamps, timezone conversions, filters and error responses.
- [x] **2. Move BookingStatus and BookingAction.** Replace direct writes to Booking::$values with typed state, construction from persisted data and explicit cancel and reschedule methods.
- [x] **3. Separate request decoding from interval, ownership and transition rules.** Preserve optional mechanic handling, actor attribution and reason validation.
- [x] **4. Extract commands and availability queries.** Bind BookingRepositoryInterface and AvailabilityCheckerInterface to the existing adapter where appropriate. Keep transactional reads and writes on one connection.
- [x] **5. Preserve row locks and database overlap protection.** Save the booking, before/after history and existing outbox messages atomically. Keep search and detail outside the write path.
- [x] **6. Verify the scenarios below.** Cover successful and rejected paths in both apps. Use plain PHP for isolated rules and real PostgreSQL sessions for database guarantees.
- [x] **7. Close the migration.** Remove superseded entry points once callers have moved. Check stale references, record exceptions and link evidence from the parent checklist. Continue with [Workshop](../workshop/README.md).

## Code ownership

See the [Laravel](../../../../apps/laravel/src/Booking/) and [Symfony](../../../../apps/symfony/src/Booking/) modules.

| Location | Responsibility |
|---|---|
| Domain | Booking owns active and cancelled state, interval validity and allowed changes. |
| Application | BookingCommands and BookingQuery use explicit ports. |
| Infrastructure/Persistence | BookingRepository maps rows and timestamps, checks ranges and translates database conflicts. |
| Presentation/Http | BookingController decodes request fields and serializes the existing response shape. |

## Acceptance scenarios

Start with [Laravel WorkshopTest](../../../../apps/laravel/tests/WorkshopTest.php) and [Symfony WorkshopTest](../../../../apps/symfony/tests/WorkshopTest.php). The comparison records the test scope and results.

| ID | Exercise | Expected outcome |
|---|---|---|
| 02-01 | Create with an unrelated vehicle or invalid interval | Reject without saving a booking, history or event. |
| 02-02 | Compare adjacent slots, overlapping slots and different mechanics | Adjacent slots and different mechanics remain independent. Active overlaps conflict. |
| 02-03 | Cancel and attempt another change | Cancellation frees the slot and records the actor and reason. Invalid transitions leave history unchanged. |
| 02-04 | Race two creates or two reschedules into one slot | At most one conflicting active booking survives, even with a stale availability result. |
| 02-05 | Race cancellation with rescheduling | Final state and history agree with one valid serial order. |
| 02-06 | Fail between save and history insertion | No partial booking, history or outbox effect remains. |
