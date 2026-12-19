# Comparison — Booking & Dependency Injection

## Scheduling guarantee

Both apps use PostgreSQL with the btree_gist extension. A partial GiST exclusion
constraint rejects overlapping active bookings for the same assigned mechanic.
The interval includes its start and excludes its end. Cancelled and unassigned
bookings leave the slot free. Availability is advisory. PostgreSQL checks each
insert and update even if a client previously observed a free slot. A competing
write waits for the other transaction and returns HTTP 409 if the conflict persists.

Cancellation and rescheduling lock the booking with SELECT FOR UPDATE before
checking its status. If cancellation commits first, the reschedule sees the
cancelled state and fails. If rescheduling commits first, cancellation records
the updated times. History snapshots and BookingCreated or BookingCancelled
outbox entries commit in the same transaction. Delivery requires a separate worker.

## Local setup

Run migrations in each app. Populate the catalogue in each database and use the
returned IDs alongside a customer and vehicle from the workshop API.

```sql
INSERT INTO services (code, name) VALUES ('INSPECT', 'Inspection') RETURNING id;
INSERT INTO mechanics (name) VALUES ('Alex') RETURNING id;
```

Use timestamps with seconds and a timezone. Search dates refer to the UTC start
date. The authenticated staff profile supplies the history actor. Cancellation requires
a nonblank reason. Creation and rescheduling default to the action name.

## Module boundaries

Both [Symfony](../../../apps/symfony/src/Booking/) and
[Laravel](../../../apps/laravel/src/Booking/) use the following flow.

| Entry point | Application operation | Rules and persistence |
|---|---|---|
| POST bookings | BookingCommands::create | Check ownership, service and optional mechanic. Insert an active booking and return 201. |
| POST cancel or reschedule | BookingCommands::cancel or reschedule | Lock and restore the booking. Reject cancelled state before decoding replacement times. Persist the change and history. |
| GET collection or detail | BookingQuery::search or find | Filter by customer, mechanic, status and UTC date. Order by start then ID and paginate. |
| GET mechanic availability | BookingQuery::available | Check an active mechanic and a half-open interval. |

BookingController accepts calendar timestamps with seconds, optional 1–6 fractional
digits and Z or a numeric offset. Responses use UTC with six fractional digits.
Invalid input returns 422, missing bookings 404 and invalid transitions or
conflicting writes 409. BookingInterval compares instants. BookingReason rejects
blank or NUL-containing input. Booking returns immutable transition results.

Symfony uses [service aliases](../../../apps/symfony/config/services.yaml) and
a PDO connection per repository service. Laravel uses
[BookingProvider](../../../apps/laravel/src/Booking/Infrastructure/BookingProvider.php) and the framework
connection. Both bind the availability and repository interfaces to the same
adapter class. Commands use one repository instance throughout each transaction.
WorkOrder and notification processing still use BookingStatus in their own SQL.

## Verification

Baseline d597a25 on PHP 8.4.28 and PostgreSQL 16 passed
WorkshopTest::test_booking_lifecycle in both applications (38 assertions each).
The fixture creates a customer, vehicle, service and mechanics with isolated IDs.

- 02-01 to 02-03 — WorkshopTest::test_booking_lifecycle covers rejected references,
  invalid times, adjacent and conflicting slots, different mechanics, UTC conversion,
  unassigned bookings, cancellation history and conflict precedence.
  BookingTest checks equivalent instants and terminal cancellation without a framework.
- 02-04 and 02-05 — assertConcurrentWritesBlocked uses two PostgreSQL sessions
  and a lock timeout for competing inserts, updates and cancellation versus a
  locking read. This verifies blocking. It does not run simultaneous HTTP requests
  through commit. The lifecycle test checks history separately.
- 02-06 — the lifecycle test throws after save and before history and verifies
  that the slot remains available.

After moving the controller, cached Symfony routes caused a 403. Refresh both
environments before running the suites.

```sh
docker compose exec -T symfony php bin/console cache:clear
docker compose exec -T -e APP_ENV=test symfony php bin/console cache:clear
sh scripts/test-symfony.sh
sh scripts/test-laravel.sh
sh scripts/contract-tests.sh
```

Both application scripts and the health contract passed. The final PHPUnit run with the Booking filter passed 4 tests and 66 assertions per application.
