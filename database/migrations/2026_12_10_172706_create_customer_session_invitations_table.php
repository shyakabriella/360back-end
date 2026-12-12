<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_session_invitations', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('customer_session_id')
                ->constrained('customer_sessions')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('token_hash', 64)->unique();

            $table->timestamp('expires_at');

            $table->timestamp('used_at')->nullable();

            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            $table->index([
                'customer_session_id',
                'expires_at',
            ], 'customer_session_invites_session_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'customer_session_invitations'
        );
    }
};
