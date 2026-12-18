# Notification delivery in Symfony and Laravel

Both apps run the same PDO worker against separate PostgreSQL databases.
Symfony uses Doctrine migration Version20261218020000 and Laravel uses
2026_12_18_020000_create_notifications. Doctrine needs individual SQL
statements here. Laravel uses one DB::unprepared batch.

BookingRepository and WorkOrderRepository write events inside their business
transactions. An insert trigger on work_order_paid_invoices records payment
even when the payment writer uses SQL directly. Payment emails include the
invoice reference and payment time. The payment table has no amount field.

## Delivery and recovery

NotificationWorker publishes to notification_queue in PostgreSQL. This avoids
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
