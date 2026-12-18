<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE import_batches (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    file_name text NOT NULL,
    status text NOT NULL DEFAULT 'pending',
    total_rows integer NOT NULL DEFAULT 0,
    processed_rows integer NOT NULL DEFAULT 0,
    failed_rows integer NOT NULL DEFAULT 0
);
CREATE TABLE import_rows (
    batch_id bigint NOT NULL REFERENCES import_batches ON DELETE CASCADE,
    row_number integer NOT NULL,
    source_hash text NOT NULL,
    sku text,
    name text,
    unit text,
    active boolean,
    status text NOT NULL DEFAULT 'pending',
    error_payload text,
    PRIMARY KEY (batch_id, row_number)
);
CREATE INDEX import_rows_sku ON import_rows(batch_id, sku, row_number);
CREATE INDEX spare_parts_normalized ON spare_parts (upper(btrim(sku)));
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE import_rows, import_batches; DROP INDEX spare_parts_normalized');
    }
};
