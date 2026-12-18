<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218010000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE spare_parts (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                sku text UNIQUE NOT NULL,
                name text NOT NULL,
                unit text NOT NULL,
                active boolean NOT NULL DEFAULT true
            );
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE inventory_balances (
                spare_part_id bigint PRIMARY KEY REFERENCES spare_parts,
                quantity bigint NOT NULL DEFAULT 0 CHECK (quantity >= 0),
                reserved bigint NOT NULL DEFAULT 0 CHECK (reserved BETWEEN 0 AND quantity),
                version bigint NOT NULL DEFAULT 0
            );
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE inventory_reservations (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                spare_part_id bigint NOT NULL REFERENCES spare_parts,
                work_order_id bigint NOT NULL REFERENCES work_orders,
                remaining bigint NOT NULL CHECK (remaining >= 0),
                consumed bigint NOT NULL DEFAULT 0 CHECK (consumed >= 0)
            );
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE inventory_transactions (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                spare_part_id bigint NOT NULL REFERENCES spare_parts,
                work_order_id bigint REFERENCES work_orders,
                reservation_id bigint REFERENCES inventory_reservations,
                type text NOT NULL CHECK (type IN ('receive','reserve','consume','release','return')),
                quantity_delta bigint NOT NULL,
                reserved_delta bigint NOT NULL,
                quantity_after bigint NOT NULL,
                reserved_after bigint NOT NULL,
                version bigint NOT NULL,
                idempotency_key text UNIQUE NOT NULL,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                UNIQUE (spare_part_id, version)
            );
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_transactions, inventory_reservations, inventory_balances, spare_parts');
    }
}
