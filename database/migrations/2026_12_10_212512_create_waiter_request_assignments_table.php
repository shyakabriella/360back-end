<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_service_requests', function (Blueprint $table) {
            $table->unique(
                ['customer_session_id', 'id'],
                'waiter_service_request_context_unique'
            );
        });

        Schema::create('waiter_request_assignments', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('customer_session_id');

            $table->foreignId('customer_service_request_id');

            $table->foreignId('waiter_session_assignment_id');

            $table->string('status', 20)
                ->default('active');

            $table->unsignedTinyInteger('active_slot')
                ->nullable();

            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('ended_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('assigned_at');

            $table->timestamp('ended_at')->nullable();

            $table->text('end_reason')->nullable();

            $table->timestamps();

            $table->foreign(
                [
                    'customer_session_id',
                    'customer_service_request_id',
                ],
                'waiter_request_session_fk'
            )
                ->references(['customer_session_id', 'id'])
                ->on('customer_service_requests')
                ->restrictOnDelete();

            $table->foreign(
                [
                    'customer_session_id',
                    'waiter_session_assignment_id',
                ],
                'waiter_request_assignment_fk'
            )
                ->references(['customer_session_id', 'id'])
                ->on('waiter_session_assignments')
                ->restrictOnDelete();

            $table->unique(
                [
                    'customer_service_request_id',
                    'active_slot',
                ],
                'waiter_request_active_unique'
            );

            $table->index(
                ['waiter_session_assignment_id', 'status'],
                'waiter_request_assignment_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiter_request_assignments');

        Schema::table('customer_service_requests', function (Blueprint $table) {
            $table->dropUnique(
                'waiter_service_request_context_unique'
            );
        });
    }
};
