<?php

namespace App;

use App\Booking\Domain\Enum\BookingStatus;
use PDO;
use RuntimeException;
use Throwable;

final class NotificationWorker
{
    private const MAX_ATTEMPTS = 5;

    private const INITIAL_BACKOFF_SECONDS = 5;

    private const LEASE_SECONDS = 60;

    private const REMINDER_HOURS = 24;

    public function __construct(private PDO $db) {}

    private function query(string $sql, array $args = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($args);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function reminders(): int
    {
        $statement = $this->db->prepare("INSERT INTO outbox_messages(event_type,payload)
            SELECT ?, jsonb_build_object('id',id,'customer_id',customer_id,'starts_at',starts_at)
            FROM bookings WHERE status=? AND starts_at > now() AND starts_at <= now()+make_interval(hours => ?)
            ON CONFLICT DO NOTHING");
        $statement->execute([EventType::AppointmentReminder->value, BookingStatus::Active->value, self::REMINDER_HOURS]);

        return $statement->rowCount();
    }

    public function failed(): array
    {
        return $this->query('SELECT event_id,event_type,aggregate_key,attempts,failed_at,last_error,published_at
            FROM outbox_messages WHERE failed_at IS NOT NULL ORDER BY failed_at');
    }

    public function retry(string $id): bool
    {
        return (bool) $this->query('UPDATE outbox_messages SET attempts=0,failed_at=NULL,last_error=NULL,available_at=now()
            WHERE event_id=? AND failed_at IS NOT NULL AND delivered_at IS NULL RETURNING event_id', [$id]);
    }

    // Each claim commits before external I/O. A stale lease cannot acknowledge a newer attempt.
    private function claim(bool $publish): ?array
    {
        $stage = $publish ? 'IS NULL' : 'IS NOT NULL';

        return $this->query("WITH candidate AS (
            SELECT event_id FROM outbox_messages m
            WHERE published_at $stage AND delivered_at IS NULL AND failed_at IS NULL AND available_at <= now()
              AND NOT EXISTS (SELECT FROM outbox_messages earlier WHERE earlier.aggregate_key=m.aggregate_key
                AND earlier.sequence_no<m.sequence_no AND earlier.delivered_at IS NULL)
            ORDER BY available_at,sequence_no LIMIT 1 FOR UPDATE SKIP LOCKED
        )
        UPDATE outbox_messages SET lease=gen_random_uuid(), attempts=attempts+1,
            available_at=now()+make_interval(secs => ?)
        FROM candidate WHERE outbox_messages.event_id=candidate.event_id RETURNING outbox_messages.*", [self::LEASE_SECONDS])[0] ?? null;
    }

    public function publish(): bool
    {
        return $this->process(true, function (array $event, EventType $type) {
            if ($this->query('SELECT 1 FROM notification_queue WHERE event_id=?', [$event['event_id']])) {
                return true;
            }
            $payload = json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR);
            $id = $payload['work_order_id'] ?? $payload['id'] ?? null;
            $subject = match ($type) {
                EventType::BookingCreated => 'Booking confirmed',
                EventType::BookingCancelled => 'Booking cancelled',
                EventType::AppointmentReminder => 'Appointment reminder',
                EventType::WorkOrderSubmittedForApproval => 'Work order awaiting your approval',
                EventType::WorkOrderCompleted => 'Work order completed',
                EventType::PaymentRecorded => 'Invoice payment received',
                EventType::WorkOrderCreated,EventType::WorkOrderStarted,EventType::WorkOrderApproved => null,
            };
            if ($subject === null) {
                return false;
            }
            if (! $id || ($type === EventType::PaymentRecorded && ! isset($payload['invoice_ref'], $payload['paid_at']))) {
                throw new RuntimeException('Incomplete notification payload');
            }
            $email = isset($payload['work_order_id'])
                ? $this->query('SELECT c.email FROM work_orders w JOIN vehicles v ON v.id=w.vehicle_id JOIN customers c ON c.id=v.customer_id WHERE w.id=?', [$id])
                : $this->query('SELECT email FROM customers WHERE id=?', [$payload['customer_id'] ?? null]);
            $body = "$subject #$id.";
            if (isset($payload['starts_at'])) {
                $body .= ' Appointment time: '.$payload['starts_at'];
            }
            if ($type === EventType::PaymentRecorded) {
                $body .= ' Invoice: '.$payload['invoice_ref'].'. Paid at '.$payload['paid_at'];
            }
            $this->query('INSERT INTO notification_queue(event_id,email,subject,body) VALUES (?,?,?,?) ON CONFLICT DO NOTHING',
                [$event['event_id'], $email[0]['email'] ?? throw new RuntimeException('Recipient unavailable'), $subject, $body]);

            return true;
        });
    }

    public function consume(callable $send): bool
    {
        return $this->process(false, function (array $event, EventType $type) use ($send) {
            $message = $this->query('SELECT * FROM notification_queue WHERE event_id=?', [$event['event_id']])[0]
                ?? throw new RuntimeException('Missing queued email');
            $payload = json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR);
            if ($type === EventType::AppointmentReminder && ! $this->query('SELECT FROM bookings
                WHERE id=? AND status=? AND starts_at=? AND starts_at>now()', [
                $payload['id'], BookingStatus::Active->value, $payload['starts_at'],
            ])) {
                return false;
            }
            $send($message);

            return false;
        });
    }

    private function process(bool $publish, callable $handle): bool
    {
        $event = $this->claim($publish);
        if (! $event) {
            return false;
        }
        $keys = [$event['event_id'], $event['lease']];
        try {
            if ($event['attempts'] > self::MAX_ATTEMPTS) {
                throw new RuntimeException('Lease expired on final attempt');
            }
            $type = EventType::tryFrom($event['event_type']) ?? throw new RuntimeException('Unknown event');
            $queued = $handle($event, $type);
        } catch (Throwable $error) {
            $this->query('UPDATE outbox_messages SET lease=NULL,last_error=?,
                failed_at=CASE WHEN attempts>=? THEN now() END,
                available_at=now()+make_interval(secs => ?)*power(2,attempts-1)
                WHERE event_id=? AND lease=?', [$error->getMessage(), self::MAX_ATTEMPTS, self::INITIAL_BACKOFF_SECONDS, ...$keys]);

            return true;
        }
        $this->query('UPDATE outbox_messages SET lease=NULL,last_error=NULL,attempts=0,available_at=now(),
            published_at=coalesce(published_at,now()),delivered_at='.($queued ? 'NULL' : 'now()').'
            WHERE event_id=? AND lease=?', $keys);

        return true;
    }
}
