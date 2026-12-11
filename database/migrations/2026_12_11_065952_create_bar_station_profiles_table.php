<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bar_station_profiles', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('preparation_station_id')
                ->unique()
                ->constrained('outlet_preparation_stations')
                ->restrictOnDelete();

            $table->string('status', 20)
                ->default('active');

            $table->string('operational_status', 20)
                ->default('closed');

            $table->unsignedSmallInteger(
                'maximum_concurrent_tickets'
            )->default(15);

            $table->unsignedSmallInteger(
                'default_preparation_minutes'
            )->default(10);

            $table->boolean('acceptance_required')
                ->default(true);

            $table->boolean('estimate_required')
                ->default(true);

            $table->boolean('automatic_priority_enabled')
                ->default(true);

            $table->timestamp(
                'operational_status_changed_at'
            )->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index([
                'status',
                'operational_status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_station_profiles');
    }
};
