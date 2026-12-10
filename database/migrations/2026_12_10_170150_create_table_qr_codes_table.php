<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('table_qr_codes', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_table_id')->unique();

            $table->string('token_hash', 64)->unique();

            $table->text('token');

            $table->unsignedInteger('version')->default(1);

            $table->string('status', 20)
                ->default('active');

            $table->foreignId('generated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('generated_at');

            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            $table->foreign(['hotel_id', 'outlet_table_id'])
                ->references(['hotel_id', 'id'])
                ->on('outlet_tables')
                ->restrictOnDelete();

            $table->index(['hotel_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_qr_codes');
    }
};
