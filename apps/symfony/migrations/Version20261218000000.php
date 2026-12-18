<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE customers ADD COLUMN is_member boolean NOT NULL DEFAULT false;
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE work_orders ADD COLUMN insured boolean NOT NULL DEFAULT false;
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE invoices (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                work_order_id bigint UNIQUE NOT NULL REFERENCES work_orders,
                customer_id bigint NOT NULL REFERENCES customers,
                status text NOT NULL DEFAULT 'ISSUED' CHECK (status IN ('ISSUED','VOID')),
                issued_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                issued_by bigint NOT NULL,
                voided_at timestamptz,
                voided_by bigint,
                void_reason text,
                labor_cents bigint NOT NULL,
                parts_cents bigint NOT NULL,
                subtotal_cents bigint NOT NULL,
                discount_cents bigint NOT NULL,
                discounts jsonb NOT NULL,
                promotion text,
                tax_bps integer NOT NULL,
                tax_cents bigint NOT NULL,
                total_cents bigint NOT NULL
            );
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE invoice_items (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                invoice_id bigint NOT NULL REFERENCES invoices ON DELETE CASCADE,
                kind text NOT NULL,
                description text NOT NULL,
                quantity bigint NOT NULL CHECK (quantity > 0),
                unit_price_cents bigint NOT NULL,
                line_total_cents bigint NOT NULL
            );
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE invoice_items, invoices');
        $this->addSql('ALTER TABLE customers DROP COLUMN is_member');
        $this->addSql('ALTER TABLE work_orders DROP COLUMN insured');
    }
}


