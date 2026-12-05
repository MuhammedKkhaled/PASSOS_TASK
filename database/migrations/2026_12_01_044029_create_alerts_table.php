<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('device_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('status', 32);
            $table->decimal('threshold', 5, 2)->nullable();
            $table->uuid('trigger_reading_id')->nullable();
            $table->string('dedupe_key');
            $table->timestampTz('episode_started_at', precision: 6)->nullable();
            $table->timestampTz('episode_ended_at', precision: 6)->nullable();
            $table->timestampTz('triggered_at', precision: 6);
            $table->decimal('peak_temperature', 5, 2)->nullable();
            $table->smallInteger('delivery_attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampTz('delivered_at', precision: 6)->nullable();
            $table->timestampTz('failed_at', precision: 6)->nullable();
            $table->timestampsTz(precision: 6);

            $table->unique(['device_id', 'type', 'dedupe_key']);
            $table->index(['device_id', 'id']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
