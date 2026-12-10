<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'customer_session_participants',
            function (Blueprint $table) {
                $table->id();

                $table->ulid('public_id')->unique();

                $table->foreignId('customer_session_id')
                    ->constrained('customer_sessions')
                    ->restrictOnDelete();

                $table->string('token_hash', 64)
                    ->unique();

                $table->string('display_name', 100)
                    ->nullable();

                $table->string('participant_type', 20)
                    ->default('guest');

                $table->string('status', 20)
                    ->default('active');

                $table->string('device_name', 100)
                    ->nullable();

                $table->timestamp('joined_at');

                $table->timestamp('last_activity_at')
                    ->nullable();

                $table->timestamp('expires_at');

                $table->timestamp('revoked_at')
                    ->nullable();

                $table->timestamps();

                $table->index([
                    'customer_session_id',
                    'status',
                ]);

                $table->index(['status', 'expires_at']);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'customer_session_participants'
        );
    }
};
