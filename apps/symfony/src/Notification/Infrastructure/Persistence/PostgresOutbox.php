<?php

namespace App\Notification\Infrastructure\Persistence;

use App\Booking\Domain\Enum\BookingStatus;
use App\Notification\Application\Outbox;
use App\Notification\Domain\Enum\EventType;
use PDO;
use RuntimeException;

final class PostgresOutbox implements Outbox
{
    public static function connect(): self
    {
        $db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $db->exec("SET TIME ZONE 'UTC'");

        return new self($db);
    }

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
    /** @phpstan-impure */
    public function claim(bool $publish): ?array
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

    public function fail(array $event, string $error, bool $terminal, int $delay): void
    {
        $this->query('UPDATE outbox_messages SET lease=NULL,last_error=?,
            failed_at=CASE WHEN ?::int=1 THEN now() END,available_at=now()+make_interval(secs => ?)
            WHERE event_id=? AND lease=?', [$error, (int) $terminal, $delay, $event['event_id'], $event['lease']]);
    }

    public function complete(array $event, bool $queued): void
    {
        $this->query('UPDATE outbox_messages SET lease=NULL,last_error=NULL,attempts=0,available_at=now(),
            published_at=coalesce(published_at,now()),delivered_at='.($queued ? 'NULL' : 'now()').'
            WHERE event_id=? AND lease=?', [$event['event_id'], $event['lease']]);

    }

    public function queued(string $id): ?array
    {
        return $this->query('SELECT * FROM notification_queue WHERE event_id=?', [$id])[0] ?? null;
    }

    public function recipient(array $payload): string
    {
        $email = isset($payload['work_order_id'])
            ? $this->query('SELECT c.email FROM work_orders w JOIN vehicles v ON v.id=w.vehicle_id JOIN customers c ON c.id=v.customer_id WHERE w.id=?', [$payload['work_order_id']])
            : $this->query('SELECT email FROM customers WHERE id=?', [$payload['customer_id'] ?? null]);

        return $email[0]['email'] ?? throw new RuntimeException('Recipient unavailable');
    }

    public function enqueue(string $id, string $email, string $subject, string $body): void
    {
        $this->query('INSERT INTO notification_queue(event_id,email,subject,body) VALUES (?,?,?,?) ON CONFLICT DO NOTHING',
            [$id, $email, $subject, $body]);

    }

    public function reminderDue(array $payload): bool
    {
        return (bool) $this->query('SELECT FROM bookings
                WHERE id=? AND status=? AND starts_at=? AND starts_at>now()', [
            $payload['id'], BookingStatus::Active->value, $payload['starts_at'],
        ]);
    }
}
