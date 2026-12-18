<?php

use App\Booking\Domain\Enum\BookingStatus;
use App\EventType;
use App\NotificationWorker;
use PHPUnit\Framework\TestCase;

final class NotificationTest extends TestCase
{
    private PDO $db;

    private NotificationWorker $worker;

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
        $this->worker = new NotificationWorker($this->db);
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
        self::assertFalse($this->worker->publish());
        $this->db->beginTransaction();
        $this->record(EventType::BookingCreated);
        $this->db->commit();
        $this->record(EventType::BookingCancelled);
        self::assertTrue($this->worker->publish());
        // Recreate a crash after the queue insert, before publication acknowledgement.
        $this->db->exec('UPDATE outbox_messages SET published_at=NULL');
        self::assertTrue($this->worker->publish());
        self::assertSame(1, $this->db->query('SELECT count(*) FROM notification_queue')->fetchColumn());
        self::assertFalse($this->worker->publish());
        $accepted = [];
        $provider = function ($mail) use (&$accepted) {
            if (! isset($accepted[$mail['event_id']])) {
                $accepted[$mail['event_id']] = $mail;
                throw new RuntimeException('Timeout after acceptance');
            }
        };
        self::assertTrue($this->worker->consume($provider));
        self::assertFalse($this->worker->consume($provider));
        self::assertFalse($this->worker->publish());
        $this->db->exec('UPDATE outbox_messages SET available_at=now(),lease=gen_random_uuid() WHERE published_at IS NOT NULL');
        self::assertTrue($this->worker->consume($provider));
        self::assertFalse($this->worker->consume($provider));
        self::assertCount(1, $accepted);
        self::assertTrue($this->worker->publish());
        self::assertTrue($this->worker->consume(function ($mail) use (&$accepted) {
            $accepted[] = $mail;
        }));
        self::assertSame(['Booking confirmed', 'Booking cancelled'], array_column($accepted, 'subject'));
    }

    public function test_poison_event_backoff_exhaustion_and_replay(): void
    {
        $this->db->exec("INSERT INTO outbox_messages(event_type,payload) VALUES ('Unknown','{}')");
        self::assertTrue($this->worker->publish());
        self::assertFalse($this->worker->publish());
        $this->record(EventType::BookingCreated, 2);
        self::assertTrue($this->worker->publish());
        for ($i = 0; $i < 5; $i++) {
            $this->db->exec('UPDATE outbox_messages SET available_at=now()');
            self::assertTrue($this->worker->consume(fn () => throw new RuntimeException('Offline')));
        }
        $failed = $this->worker->failed();
        self::assertSame('Offline', $failed[0]['last_error']);
        self::assertTrue($this->worker->retry($failed[0]['event_id']));
        self::assertFalse($this->worker->retry($failed[0]['event_id']));
        self::assertTrue($this->worker->consume(fn () => null));
        self::assertSame([], $this->worker->failed());
    }

    public function test_reminder_deduplication_and_cancellation(): void
    {
        self::assertSame(1, $this->worker->reminders());
        self::assertSame(0, $this->worker->reminders());
        self::assertTrue($this->worker->publish());
        $this->db->prepare('UPDATE bookings SET status=?')->execute([BookingStatus::Cancelled->value]);
        $sent = false;
        self::assertTrue($this->worker->consume(function () use (&$sent) {
            $sent = true;
        }));
        self::assertFalse($sent);
    }

    public function test_abandoned_claim_and_publication_replay(): void
    {
        $this->record(EventType::BookingCreated);
        $this->db->exec("UPDATE outbox_messages SET lease=gen_random_uuid(),attempts=5,available_at=now()+interval '1 minute'");
        self::assertFalse($this->worker->publish());
        $this->db->exec('UPDATE outbox_messages SET available_at=now()');
        self::assertTrue($this->worker->publish());
        $failure = $this->worker->failed()[0];
        self::assertNull($failure['published_at']);
        self::assertTrue($this->worker->retry($failure['event_id']));
        self::assertTrue($this->worker->publish());
        $sent = [];
        $this->worker->consume(function ($mail) use (&$sent) {
            $sent[] = $mail;
        });
        self::assertSame([$failure['event_id']], array_column($sent, 'event_id'));
    }

    public function test_order_emails(): void
    {
        $sent = [];
        foreach ([EventType::WorkOrderCreated, EventType::WorkOrderSubmittedForApproval, EventType::PaymentRecorded, EventType::WorkOrderCompleted] as $type) {
            $this->db->prepare("INSERT INTO outbox_messages(event_type,payload) VALUES (?,jsonb_build_object('work_order_id',1,'invoice_ref','INV','paid_at',now()))")->execute([$type->value]);
            self::assertTrue($this->worker->publish());
            $this->worker->consume(function ($mail) use (&$sent) {
                $sent[] = $mail;
            });
        }
        self::assertSame(['Work order awaiting your approval', 'Invoice payment received', 'Work order completed'], array_column($sent, 'subject'));
        self::assertStringContainsString('INV', $sent[1]['body']);
    }
}
