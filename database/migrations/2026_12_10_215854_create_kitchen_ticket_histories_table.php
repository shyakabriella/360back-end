<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kitchen_ticket_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('kitchen_ticket_id')
                ->constrained('kitchen_tickets')
                ->restrictOnDelete();

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('actor_type', 20);

            $table->string('event', 60);

            $table->string('previous_status', 30)
                ->nullable();

            $table->string('new_status', 30)
                ->nullable();

            $table->json('details')->nullable();

            $table->text('reason')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['kitchen_ticket_id', 'created_at'],
                'kitchen_history_ticket_time_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_ticket_histories');
    }
};
