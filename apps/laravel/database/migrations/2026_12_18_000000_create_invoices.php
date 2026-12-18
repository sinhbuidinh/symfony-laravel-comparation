<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE customers ADD COLUMN is_member boolean NOT NULL DEFAULT false;
            ALTER TABLE work_orders ADD COLUMN insured boolean NOT NULL DEFAULT false;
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

    public function down(): void
    {
        DB::unprepared('DROP TABLE invoice_items, invoices; ALTER TABLE customers DROP COLUMN is_member; ALTER TABLE work_orders DROP COLUMN insured');
    }
};

