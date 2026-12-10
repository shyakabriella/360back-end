<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_session_participants', function (Blueprint $table) {
            $table->unique(
                ['customer_session_id', 'id'],
                'service_participant_session_unique'
            );
        });

        Schema::create('customer_service_requests', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('customer_session_id')
                ->constrained('customer_sessions')
                ->restrictOnDelete();

            $table->foreignId('customer_session_participant_id');

            $table->uuid('idempotency_key');

            $table->string('request_type', 30);

            $table->string('status', 30)
                ->default('pending');

            $table->string('priority', 20)
                ->default('normal');

            $table->unsignedTinyInteger('active_slot')
                ->nullable();

            $table->text('customer_note')->nullable();

            $table->text('staff_note')->nullable();

            $table->foreignId('acknowledged_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('completed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('requested_at');

            $table->timestamp('acknowledged_at')->nullable();

            $table->timestamp('started_at')->nullable();

            $table->timestamp('completed_at')->nullable();

            $table->timestamp('cancelled_at')->nullable();

            $table->timestamp('rejected_at')->nullable();

            $table->timestamp('escalated_at')->nullable();

            $table->timestamp('response_due_at')->nullable();

            $table->text('closure_reason')->nullable();

            $table->timestamps();

            $table->foreign(
                [
                    'customer_session_id',
                    'customer_session_participant_id',
                ],
                'service_request_participant_session_fk'
            )
                ->references(['customer_session_id', 'id'])
                ->on('customer_session_participants')
                ->restrictOnDelete();

            $table->unique(
                [
                    'customer_session_participant_id',
                    'idempotency_key',
                ],
                'service_request_idempotency_unique'
            );

            $table->unique(
                [
                    'customer_session_participant_id',
                    'request_type',
                    'active_slot',
                ],
                'service_request_active_slot_unique'
            );

            $table->index([
                'customer_session_id',
                'status',
            ]);

            $table->index([
                'status',
                'response_due_at',
            ]);

            $table->index([
                'request_type',
                'requested_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_service_requests');

        Schema::table('customer_session_participants', function (Blueprint $table) {
            $table->dropUnique(
                'service_participant_session_unique'
            );
        });
    }
};
