# Notification delivery in Symfony and Laravel

Both apps run separate PDO workers against separate PostgreSQL databases.
Symfony uses Doctrine migration Version20261218020000 and Laravel uses
2026_12_18_020000_create_notifications. Doctrine needs individual SQL
statements here. Laravel uses one DB::unprepared batch.

BookingRepository and WorkOrderRepository write events inside their business
transactions. An insert trigger on work_order_paid_invoices records payment
even when the payment writer uses SQL directly. Payment emails include the
invoice reference and payment time. The payment table has no amount field.

## Delivery and recovery

PublishMessage uses PostgresOutbox to publish to notification_queue in PostgreSQL. This avoids
a second service dependency and adds polling load to the application database.
RabbitMQ, Messenger and Laravel Queue are outside this implementation.
The queue stores the rendered email and recipient at first publication.
Restrict database access and set a retention policy for delivered records.
Deleting an outbox row also deletes its queued email.

Workers claim one row with SKIP LOCKED and a 60-second lease. Only the current
lease can update the outcome. A unique event UUID protects the interval between
queue insertion and publication acknowledgement. The same UUID goes to the
provider to handle a crash or timeout after acceptance.

Each stage allows five attempts with delays of 5, 10, 20 and 40 seconds after
errors. A lost worker costs one attempt and the remaining lease time. A failed
row with no published_at needs publication replay. A published failure retries
the stored email. Replay resets the stage budget and keeps the original UUID.

Within one booking or work order the earliest unfinished outbox sequence goes
first, including during backoff. A terminal failure pauses that aggregate until
replayed. Unrelated aggregates can proceed. Sequence reflects insertion order
for new events. Review legacy rows before enabling delivery because migration
assigns sequence numbers to existing data without historical ordering guarantees.

## Verification

Both apps have NotificationTest for queue and provider failures and WorkOrderTest
for the payment trigger alongside workflow events. Run composer coverage inside
each app container. The tests simulate provider acceptance with a callback.

### Migration evidence

Both frameworks use the same event contract in separate source trees. Identity owns AuditAction and writes security_audit independently of delivery.

| EventType | Transaction and payload | Publication |
|---|---|---|
| BookingCreated, BookingCancelled | BookingRepository records the booking snapshot with id, customer_id and starts_at alongside history. | Confirmation or cancellation to the customer |
| AppointmentReminder | A single insert selects active bookings starting in (now, now + 24 hours]. The unique key is id plus starts_at. The payload also includes customer_id. | Recheck status and appointment time before sending |
| WorkOrderSubmittedForApproval, WorkOrderCompleted | WorkOrderRepository records work_order_id, version and actor_id with the transition. | Approval request or completion to the vehicle owner |
| WorkOrderCreated, WorkOrderApproved, WorkOrderStarted | Same work-order transaction and payload | Complete without sending mail |
| PaymentRecorded | The payment insert trigger captures the row including work_order_id, invoice_ref and paid_at. | Receipt to the vehicle owner |

Each booking or work order has its own sequence of pending events. Except for reminder scheduling, deduplication applies to the event UUID. Producers retain their local SQL to share the business transaction. The worker connection is separate.

2026-12-19, working tree based on 29ba51d. Phases 1–7 cover Laravel and Symfony. Run vendor/bin/phpunit tests/NotificationTest.php in each container with PostgreSQL. Each suite uses temporary tables and a provider callback. The concurrency test uses a disposable schema shared by two PDO sessions.

| Scenario | NotificationTest method | Result in both apps |
|---|---|---|
| 06-01, 06-03, 06-04 | test_commit_rollback_duplicate_publication_and_timeout | Rollback left no row. Republish retained one queue entry and the provider accepted one confirmation before cancellation. |
| 06-02 | test_concurrent_claim_and_stale_acknowledgement, test_abandoned_claim_and_publication_replay | The second session skipped the lock and live lease. Stale success and failure could not change the new lease. |
| 06-05 | test_poison_event_backoff_exhaustion_and_replay | Unrelated work progressed and replay succeeded once. |
| 06-06 | test_reminder_deduplication_and_cancellation, test_order_emails | Duplicate scheduling and cancelled reminders were suppressed. Order and payment subjects matched. |

The CLI smoke check used a disposable schema per container with a customer and an active booking one hour ahead. A loopback HTTP endpoint returned 204 only when Idempotency-Key matched the JSON event_id. Running reminders twice returned 1 then 0. After publish, marking the row failed allowed retry UUID once (exit 0 then 1). Consume cleared the pending delivery and failed printed []. Work scheduled and delivered a second booking before the six-second test timeout. Both rows had delivered_at set.

Symfony test and prod caches cleared and debug:router succeeded. Laravel route:list still cannot infer the namespace. Direct kernel inspection checked 34 routes and resolved Outbox to PostgresOutbox. Both containers resolved RunNotifications through the shared script.

The test-laravel.sh and test-symfony.sh scripts reached PHPStan after validation, lint and formatting. After correcting the loop and marking claims impure, Pint, composer analyse and composer coverage passed in both containers. Each suite passed 41 tests with 635 assertions, including six notification tests with 50 assertions. Line coverage reached 93.66% in Laravel and 93.39% in Symfony. scripts/contract-tests.sh passed all four health probes. Phase 7 is complete. Continue with Shared and bootstrap.
