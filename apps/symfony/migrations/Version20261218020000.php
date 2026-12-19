<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218020000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE outbox_messages
                ADD COLUMN sequence_no bigint GENERATED ALWAYS AS IDENTITY,
                ADD COLUMN aggregate_key text GENERATED ALWAYS AS (
                    CASE WHEN payload->>'work_order_id' IS NOT NULL THEN 'order/' || (payload->>'work_order_id')
                         ELSE 'booking/' || (payload->>'id') END
                ) STORED,
                ADD COLUMN available_at timestamptz NOT NULL DEFAULT now(),
                ADD COLUMN lease uuid,
                ADD COLUMN failed_at timestamptz,
                ADD COLUMN last_error text,
                ADD COLUMN delivered_at timestamptz;
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX pending_notifications ON outbox_messages(aggregate_key, sequence_no)
                WHERE delivered_at IS NULL;
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX due_notifications ON outbox_messages(available_at)
                WHERE delivered_at IS NULL AND failed_at IS NULL;
            SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX one_reminder ON outbox_messages ((payload->>'id'), (payload->>'starts_at'))
                WHERE event_type = 'AppointmentReminder';

            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE notification_queue (
                event_id uuid PRIMARY KEY REFERENCES outbox_messages ON DELETE CASCADE,
                email text NOT NULL, subject text NOT NULL, body text NOT NULL
            );

            SQL);
        $this->addSql(<<<'SQL'
            CREATE FUNCTION record_payment_notification() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                INSERT INTO outbox_messages(event_type,payload) VALUES ('PaymentRecorded',to_jsonb(NEW));
                RETURN NEW;
            END $$;
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TRIGGER payment_notification AFTER INSERT ON work_order_paid_invoices
                FOR EACH ROW EXECUTE FUNCTION record_payment_notification();
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DROP TRIGGER payment_notification ON work_order_paid_invoices;
            SQL);
        $this->addSql(<<<'SQL'
            DROP FUNCTION record_payment_notification();
            SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE notification_queue;
            SQL);
        $this->addSql(<<<'SQL'
            DROP INDEX one_reminder;
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE outbox_messages DROP COLUMN sequence_no, DROP COLUMN aggregate_key,
                DROP COLUMN available_at, DROP COLUMN lease, DROP COLUMN failed_at,
                DROP COLUMN last_error, DROP COLUMN delivered_at;
            SQL);
    }
}
