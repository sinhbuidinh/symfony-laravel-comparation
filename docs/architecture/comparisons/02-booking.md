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
date. Until authentication is available, actor_id is caller-supplied and defaults
to the booking customer. This attribution is unverified. Cancellation requires
a nonblank reason. Creation and rescheduling default to the action name.

## Fair architecture comparison

| Criterion | Symfony | Laravel | Evidence |
|---|---|---|---|
| Setup/configuration | | | |
| Number/type of classes | | | |
| Dependency boundaries | | | |
| Testability | | | |
| Error handling | | | |
| Maintainability | | | |

## Framework-native comparison

| Capability | Symfony-native approach | Laravel-native approach | Trade-off |
|---|---|---|---|
| | | | |

## Change experiments
1. Requirement change:
   - Symfony impact:
   - Laravel impact:
   - Tests:
2. Requirement change:
   - Symfony impact:
   - Laravel impact:
   - Tests:

## Findings
- What Symfony made easier:
- What Laravel made easier:
- What required custom code:
- What is framework-independent:
- Risks/limitations:

## Evidence
- Source files:
- Tests:
- Commands:
- Metrics:

## Conclusion
Do not declare a universal winner. State which approach is preferable for this feature and under what constraints.
