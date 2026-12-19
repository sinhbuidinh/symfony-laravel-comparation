<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215010000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS btree_gist
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE services (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                code text UNIQUE NOT NULL, name text NOT NULL, active boolean NOT NULL DEFAULT true,
                base_price numeric(14,2) NOT NULL DEFAULT 0 CHECK (base_price >= 0)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE mechanics (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                name text NOT NULL, active boolean NOT NULL DEFAULT true
            )
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicles ADD CONSTRAINT vehicles_id_owner UNIQUE (id, customer_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE bookings (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                customer_id bigint NOT NULL REFERENCES customers,
                vehicle_id bigint NOT NULL,
                FOREIGN KEY (vehicle_id, customer_id) REFERENCES vehicles(id, customer_id),
                service_id bigint NOT NULL REFERENCES services,
                mechanic_id bigint REFERENCES mechanics,
                starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL,
                CHECK (starts_at < ends_at),
                status text NOT NULL CHECK (status IN ('active','cancelled')),
                EXCLUDE USING gist (mechanic_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
                    WHERE (status = 'active' AND mechanic_id IS NOT NULL)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX booking_schedule ON bookings(starts_at, id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE booking_histories (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                booking_id bigint NOT NULL REFERENCES bookings,
                actor_id bigint NOT NULL, reason text NOT NULL,
                old_status text, new_status text NOT NULL,
                before_values jsonb, after_values jsonb NOT NULL,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp()
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE outbox_messages (
                event_id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                event_type text NOT NULL, payload jsonb NOT NULL,
                occurred_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                published_at timestamptz, attempts integer NOT NULL DEFAULT 0
            );
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE outbox_messages, booking_histories, bookings, mechanics, services');
        $this->addSql('ALTER TABLE vehicles DROP CONSTRAINT vehicles_id_owner');
    }
}
