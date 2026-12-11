<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('kitchen_station_profile_id')
                ->constrained('kitchen_station_profiles')
                ->restrictOnDelete();

            $table->ulid('order_public_id');

            $table->ulid('preparation_batch_public_id')
                ->unique();

            $table->string('order_number', 100);

            $table->string('table_name_snapshot', 150)
                ->nullable();

            $table->string('status', 30)
                ->default('pending');

            $table->string('priority', 20)
                ->default('normal');

            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('accepted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('collected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->unsignedSmallInteger(
                'estimated_preparation_minutes'
            )->nullable();

            $table->text('preparation_note')->nullable();

            $table->timestamp('received_at');

            $table->timestamp('accepted_at')->nullable();

            $table->timestamp('preparation_started_at')
                ->nullable();

            $table->timestamp('estimated_ready_at')
                ->nullable();

            $table->timestamp('ready_at')->nullable();

            $table->timestamp('collected_at')->nullable();

            $table->timestamp('cancelled_at')->nullable();

            $table->timestamp('rejected_at')->nullable();

            $table->text('closure_reason')->nullable();

            $table->timestamps();

            $table->index(
                ['kitchen_station_profile_id', 'status'],
                'kitchen_ticket_profile_status_index'
            );

            $table->index(
                ['status', 'estimated_ready_at'],
                'kitchen_ticket_delay_index'
            );

            $table->index('order_public_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_tickets');
    }
};
