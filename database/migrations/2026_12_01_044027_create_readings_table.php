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
        Schema::create('readings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('device_id')->constrained()->cascadeOnDelete();
            $table->uuid('reading_id')->unique();
            $table->timestampTz('recorded_at', precision: 6);
            $table->timestampTz('received_at', precision: 6);
            $table->decimal('temperature', 5, 2);
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->smallInteger('battery')->nullable();
            $table->string('source', 32);
            $table->timestampTz('created_at', precision: 6)->useCurrent();

            $table->index(['device_id', 'recorded_at', 'reading_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('readings');
    }
};
