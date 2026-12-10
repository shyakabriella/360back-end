<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'customer_session_histories',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('customer_session_id')
                    ->constrained('customer_sessions')
                    ->restrictOnDelete();

                $table->foreignId('performed_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->string('actor_type', 20);

                $table->string('event', 50);

                $table->string('previous_status', 30)
                    ->nullable();

                $table->string('new_status', 30)
                    ->nullable();

                $table->text('reason')->nullable();

                $table->timestamp('created_at')
                    ->useCurrent();

                $table->index([
                    'customer_session_id',
                    'created_at',
                ]);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'customer_session_histories'
        );
    }
};
