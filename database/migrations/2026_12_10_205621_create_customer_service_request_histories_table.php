<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'customer_service_request_histories',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('customer_service_request_id')
                    ->constrained('customer_service_requests', indexName: 'service_history_request_fk')
                    ->restrictOnDelete();

                $table->foreignId('performed_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->foreignId('customer_session_participant_id')
                    ->nullable();

                $table->foreign(
                    'customer_session_participant_id',
                    'service_history_participant_fk'
                )
                    ->references('id')
                    ->on('customer_session_participants')
                    ->restrictOnDelete();

                $table->string('actor_type', 20);

                $table->string('event', 50);

                $table->string('previous_status', 30)
                    ->nullable();

                $table->string('new_status', 30)
                    ->nullable();

                $table->text('reason')->nullable();

                $table->timestamp('created_at')
                    ->useCurrent();

                $table->index(
                    [
                        'customer_service_request_id',
                        'created_at',
                    ],
                    'service_history_request_created_index'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'customer_service_request_histories'
        );
    }
};
