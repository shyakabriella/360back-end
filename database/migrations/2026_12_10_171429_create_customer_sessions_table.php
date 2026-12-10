<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_id');

            $table->foreignId('outlet_table_id');

            $table->foreignId('table_qr_code_id')
                ->nullable()
                ->constrained('table_qr_codes')
                ->restrictOnDelete();

            $table->unsignedInteger('qr_version')
                ->nullable();

            $table->string('status', 30)
                ->default('pending');

            $table->unsignedTinyInteger('active_slot')
                ->nullable();

            $table->string('source', 30)
                ->default('qr');

            $table->unsignedSmallInteger('guest_count')
                ->default(1);

            $table->foreignId('opened_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('requested_at');

            $table->timestamp('request_expires_at')
                ->nullable();

            $table->timestamp('started_at')->nullable();

            $table->timestamp('last_activity_at')
                ->nullable();

            $table->timestamp('payment_requested_at')
                ->nullable();

            $table->timestamp('closed_at')->nullable();

            $table->text('closure_reason')->nullable();

            $table->timestamps();

            $table->unique([
                'outlet_table_id',
                'active_slot',
            ]);

            $table->foreign(['hotel_id', 'outlet_id'])
                ->references(['hotel_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();

            $table->foreign([
                'outlet_id',
                'outlet_table_id',
            ])
                ->references(['outlet_id', 'id'])
                ->on('outlet_tables')
                ->restrictOnDelete();

            $table->index(['hotel_id', 'status']);

            $table->index(['outlet_id', 'status']);

            $table->index(['outlet_table_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_sessions');
    }
};
