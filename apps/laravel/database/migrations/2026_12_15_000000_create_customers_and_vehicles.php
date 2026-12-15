<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing installations already have the original SQL baseline.
        if (! Schema::hasTable('customers')) {
            Schema::create('customers', function (Blueprint $table) {
                $table->id()->generatedAs()->always();
                $table->string('name', 150);
                $table->string('email', 254)->unique();
                $table->string('phone', 30);
                $table->timestampTz('created_at')->useCurrent();
            });
            DB::statement('ALTER TABLE customers
                ADD CHECK (length(trim(name)) > 0),
                ADD CHECK (email = lower(trim(email))),
                ADD CHECK (length(phone) >= 5)');
        }

        if (! Schema::hasTable('vehicles')) {
            Schema::create('vehicles', function (Blueprint $table) {
                $table->id()->generatedAs()->always();
                $table->foreignId('customer_id')->constrained()->restrictOnDelete();
                $table->string('plate_number', 20)->unique();
                $table->string('make', 100);
                $table->string('model', 100);
                $table->smallInteger('year');
                $table->timestampTz('created_at')->useCurrent();
                $table->index(['customer_id', 'id'], 'vehicles_owner_idx');
            });
            DB::statement("ALTER TABLE vehicles
                ADD CHECK (plate_number ~ '^[A-Z0-9]+$'),
                ADD CHECK (length(trim(make)) > 0),
                ADD CHECK (length(trim(model)) > 0),
                ADD CHECK (year >= 1886)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('customers');
    }
};
