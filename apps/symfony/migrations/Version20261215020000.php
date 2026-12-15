<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215020000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE work_orders (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                vehicle_id bigint NOT NULL REFERENCES vehicles,
                booking_id bigint REFERENCES bookings,
                created_by bigint NOT NULL,
                status text NOT NULL DEFAULT 'DRAFT',
                version bigint NOT NULL DEFAULT 1,
                mechanic_id bigint REFERENCES mechanics,
                assigned_by bigint,
                findings text,
                estimate jsonb,
                completed_items jsonb,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp()
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX work_order_vehicle ON work_orders(vehicle_id, id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE work_order_history (
                work_order_id bigint REFERENCES work_orders,
                version bigint,
                old_status text,
                new_status text NOT NULL,
                actor_id bigint NOT NULL,
                reason text,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                PRIMARY KEY(work_order_id, version)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE work_order_approvers (
                actor_id bigint PRIMARY KEY,
                token_hash text NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE work_order_paid_invoices (
                work_order_id bigint PRIMARY KEY REFERENCES work_orders,
                invoice_ref text UNIQUE NOT NULL CHECK (btrim(invoice_ref) <> ''),
                paid_at timestamptz NOT NULL DEFAULT clock_timestamp()
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE work_order_paid_invoices, work_order_approvers, work_order_history, work_orders');
    }
}
