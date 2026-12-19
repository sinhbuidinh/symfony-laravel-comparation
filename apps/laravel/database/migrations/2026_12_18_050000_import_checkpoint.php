<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE import_batches
    ADD COLUMN last_processed_row integer GENERATED ALWAYS AS (processed_rows) STORED,
    ADD COLUMN worker_active boolean NOT NULL DEFAULT false;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE import_batches DROP COLUMN worker_active, DROP COLUMN last_processed_row');
    }
};
