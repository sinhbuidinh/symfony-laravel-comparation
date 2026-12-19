<?php

use App\Booking\Domain\Enum\BookingStatus;
use App\Notification\Application\ConsumeMessage;
use App\Notification\Application\ProcessMessage;
use App\Notification\Application\PublishMessage;
use App\Notification\Domain\Enum\EventType;
use App\Notification\Infrastructure\Persistence\PostgresOutbox;
use PHPUnit\Framework\TestCase;

final class NotificationTest extends TestCase
{
    private PDO $db;

    private PostgresOutbox $outbox;

    private PublishMessage $publisher;

    private ConsumeMessage $consumer;

    protected function setUp(): void
    {
        $this->db = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $active = BookingStatus::Active->value;
        $this->db->exec("CREATE TEMP TABLE outbox_messages (LIKE public.outbox_messages INCLUDING ALL);
            CREATE TEMP TABLE notification_queue (LIKE public.notification_queue INCLUDING ALL);
            CREATE TEMP TABLE customers AS SELECT 1 AS id,'alice@example.org' AS email;
            CREATE TEMP TABLE bookings AS SELECT 1 AS id,1 AS customer_id,now()+interval '1 hour' AS starts_at,'$active' AS status;
            CREATE TEMP TABLE vehicles AS SELECT 1 AS id,1 AS customer_id;
            CREATE TEMP TABLE work_orders AS SELECT 1 AS id,1 AS vehicle_id");
        $this->outbox = new PostgresOutbox($this->db);
        $processor = new ProcessMessage($this->outbox);
        $this->publisher = new PublishMessage($this->outbox, $processor);
        $this->consumer = new ConsumeMessage($this->outbox, $processor);
    }

    public function test_concurrent_claim_and_stale_acknowledgement(): void
    {
        $schema = 'claims_'.bin2hex(random_bytes(6));
        $other = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
        $this->db->exec("CREATE SCHEMA $schema");
        try {
            $this->db->exec("CREATE TABLE $schema.outbox_messages (LIKE public.outbox_messages INCLUDING ALL);
                SET search_path TO $schema, pg_temp");
            $other->exec("SET search_path TO $schema; SET statement_timeout TO '2s'");
            $second = new PostgresOutbox($other);
            $this->record(EventType::BookingCreated);
            $this->db->beginTransaction();
            $first = $this->outbox->claim(true);
            self::assertNotNull($first);
            self::assertNull($second->claim(true));
            $this->db->commit();
            self::assertNull($second->claim(true));
            $this->db->exec('UPDATE outbox_messages SET available_at=now()');
            $next = $second->claim(true);
            self::assertNotNull($next);
            self::assertNotSame($first['lease'], $next['lease']);
            $this->outbox->complete($first, false);
            $this->outbox->fail($first, 'late', true, 5);
            self::assertSame($next['lease'], $other->query('SELECT lease FROM outbox_messages WHERE delivered_at IS NULL AND failed_at IS NULL')->fetchColumn());
        } finally {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->db->exec("DROP SCHEMA $schema CASCADE");
        }
    }

    private function record(EventType $type, int $id = 1): void
    {
        $this->db->prepare("INSERT INTO outbox_messages(event_type,payload) VALUES (?,jsonb_build_object('id',?::int,'customer_id',1))")->execute([$type->value, $id]);
    }

    public function test_commit_rollback_duplicate_publication_and_timeout(): void
    {
        $this->db->beginTransaction();
        $this->record(EventType::BookingCreated);
        $this->db->rollBack();
        self::assertFalse($this->publisher->publish());
        $this->db->beginTransaction();
        $this->record(EventType::BookingCreated);
        $this->db->commit();
        $this->record(EventType::BookingCancelled);
        self::assertTrue($this->publisher->publish());
        // Recreate a crash after the queue insert, before publication acknowledgement.
        $this->db->exec('UPDATE outbox_messages SET published_at=NULL');
        self::assertTrue($this->publisher->publish());
        self::assertSame(1, $this->db->query('SELECT count(*) FROM notification_queue')->fetchColumn());
        self::assertFalse($this->publisher->publish());
        $accepted = [];
        $provider = function ($mail) use (&$accepted) {
            if (! isset($accepted[$mail['event_id']])) {
                $accepted[$mail['event_id']] = $mail;
                throw new RuntimeException('Timeout after acceptance');
            }
        };
        self::assertTrue($this->consumer->consume($provider));
        self::assertFalse($this->consumer->consume($provider));
        self::assertFalse($this->publisher->publish());
        $this->db->exec('UPDATE outbox_messages SET available_at=now(),lease=gen_random_uuid() WHERE published_at IS NOT NULL');
        self::assertTrue($this->consumer->consume($provider));
        self::assertFalse($this->consumer->consume($provider));
        self::assertCount(1, $accepted);
        self::assertTrue($this->publisher->publish());
        self::assertTrue($this->consumer->consume(function ($mail) use (&$accepted) {
            $accepted[] = $mail;
        }));
        self::assertSame(['Booking confirmed', 'Booking cancelled'], array_column($accepted, 'subject'));
    }

    public function test_poison_event_backoff_exhaustion_and_replay(): void
    {
        $this->db->exec("INSERT INTO outbox_messages(event_type,payload) VALUES ('Unknown','{}')");
        self::assertTrue($this->publisher->publish());
        self::assertFalse($this->publisher->publish());
        $this->record(EventType::BookingCreated, 2);
        self::assertTrue($this->publisher->publish());
        for ($i = 0; $i < 5; $i++) {
            $this->db->exec('UPDATE outbox_messages SET available_at=now()');
            self::assertTrue($this->consumer->consume(fn () => throw new RuntimeException('Offline')));
        }
        $failed = $this->outbox->failed();
        self::assertSame('Offline', $failed[0]['last_error']);
        self::assertTrue($this->outbox->retry($failed[0]['event_id']));
        self::assertFalse($this->outbox->retry($failed[0]['event_id']));
        self::assertTrue($this->consumer->consume(fn () => null));
        self::assertSame([], $this->outbox->failed());
    }

    public function test_reminder_deduplication_and_cancellation(): void
    {
        self::assertSame(1, $this->outbox->reminders());
        self::assertSame(0, $this->outbox->reminders());
        self::assertTrue($this->publisher->publish());
        $this->db->prepare('UPDATE bookings SET status=?')->execute([BookingStatus::Cancelled->value]);
        $sent = false;
        self::assertTrue($this->consumer->consume(function () use (&$sent) {
            $sent = true;
        }));
        self::assertFalse($sent);
    }

    public function test_abandoned_claim_and_publication_replay(): void
    {
        $this->record(EventType::BookingCreated);
        $this->db->exec("UPDATE outbox_messages SET lease=gen_random_uuid(),attempts=5,available_at=now()+interval '1 minute'");
        self::assertFalse($this->publisher->publish());
        $this->db->exec('UPDATE outbox_messages SET available_at=now()');
        self::assertTrue($this->publisher->publish());
        $failure = $this->outbox->failed()[0];
        self::assertNull($failure['published_at']);
        self::assertTrue($this->outbox->retry($failure['event_id']));
        self::assertTrue($this->publisher->publish());
        $sent = [];
        $this->consumer->consume(function ($mail) use (&$sent) {
            $sent[] = $mail;
        });
        self::assertSame([$failure['event_id']], array_column($sent, 'event_id'));
    }

    public function test_order_emails(): void
    {
        $sent = [];
        foreach ([EventType::WorkOrderCreated, EventType::WorkOrderSubmittedForApproval, EventType::PaymentRecorded, EventType::WorkOrderCompleted] as $type) {
            $this->db->prepare("INSERT INTO outbox_messages(event_type,payload) VALUES (?,jsonb_build_object('work_order_id',1,'invoice_ref','INV','paid_at',now()))")->execute([$type->value]);
            self::assertTrue($this->publisher->publish());
            $this->consumer->consume(function ($mail) use (&$sent) {
                $sent[] = $mail;
            });
        }
        self::assertSame(['Work order awaiting your approval', 'Invoice payment received', 'Work order completed'], array_column($sent, 'subject'));
        self::assertStringContainsString('INV', $sent[1]['body']);
    }
}
