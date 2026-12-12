<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('hotel_id');
            $table->foreignId('outlet_id');
            $table->foreign(['hotel_id', 'outlet_id'])->references(['hotel_id', 'id'])->on('outlets')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('location', 150)->nullable();
            $table->char('currency', 3);
            $table->unsignedTinyInteger('precision');
            $table->string('timezone', 64);
            $table->boolean('active')->default(true);
            $table->unique(['outlet_id', 'code']);
            $table->index(['hotel_id', 'outlet_id', 'id']);
            $table->timestamps();
        });

        Schema::create('cashier_register_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->index(['register_id', 'user_id', 'ended_at']);
        });

        Schema::create('cashier_shifts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('active_register_id')->nullable()->unique()->constrained('cash_registers')->restrictOnDelete();
            $table->foreignId('active_user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->char('currency', 3);
            $table->unsignedTinyInteger('precision');
            $table->string('timezone', 64);
            $table->string('register_name', 150);
            $table->string('register_code', 30);
            $table->string('cashier_name');
            $table->string('hotel_name');
            $table->string('outlet_name', 150);
            $table->string('opening_key', 100);
            $table->char('opening_fingerprint', 64);
            $table->unsignedBigInteger('opening_minor');
            $table->timestamp('opened_at');
            $table->timestamp('closing_requested_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->json('closing_snapshot')->nullable();
            $table->unique(['register_id', 'user_id', 'opening_key']);
            $table->index(['register_id', 'opened_at', 'id']);
        });

        Schema::create('cashier_denominations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->unsignedBigInteger('minor_value');
            $table->string('kind', 8);
            $table->boolean('active')->default(true);
            $table->unique(['register_id', 'minor_value', 'kind']);
        });

        Schema::create('cashier_counts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shift_id')->constrained('cashier_shifts')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('purpose', 12);
            $table->string('request_key', 100);
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('counted_minor');
            $table->bigInteger('expected_minor')->nullable();
            $table->bigInteger('difference_minor')->nullable();
            $table->json('denominations')->nullable();
            $table->json('components')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('counted_at');
            $table->unique(['shift_id', 'request_key']);
        });

        Schema::create('cashier_movements', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shift_id')->constrained('cashier_shifts')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 24);
            $table->string('direction', 8);
            $table->unsignedBigInteger('amount_minor');
            $table->string('source_id', 100);
            $table->string('payment_reference', 100)->nullable();
            $table->boolean('late')->default(false);
            $table->timestamp('occurred_at');
            $table->timestamp('recorded_at');
            $table->unique(['type', 'source_id']);
            $table->index(['shift_id', 'late', 'id']);
        });

        Schema::create('cashier_register_history', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->ulid('subject');
            $table->json('details');
            $table->timestamp('recorded_at');
            $table->index(['register_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['cashier_register_history', 'cashier_movements', 'cashier_counts', 'cashier_denominations', 'cashier_shifts', 'cashier_register_assignments', 'cash_registers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
