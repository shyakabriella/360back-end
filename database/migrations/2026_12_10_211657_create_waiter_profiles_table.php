<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waiter_profiles', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_id');

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('status', 20)
                ->default('active');

            $table->string('availability_status', 20)
                ->default('off_duty');

            $table->unsignedSmallInteger('maximum_tables')
                ->default(5);

            $table->boolean('automatic_assignment_enabled')
                ->default(true);

            $table->timestamp('availability_changed_at')
                ->nullable();

            $table->timestamp('last_assigned_at')
                ->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->foreign(
                ['hotel_id', 'outlet_id'],
                'waiter_profile_hotel_outlet_fk'
            )
                ->references(['hotel_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();

            $table->unique(
                ['outlet_id', 'user_id'],
                'waiter_profile_outlet_user_unique'
            );

            $table->unique(
                ['outlet_id', 'id'],
                'waiter_profile_outlet_id_unique'
            );

            $table->index(
                [
                    'outlet_id',
                    'status',
                    'availability_status',
                ],
                'waiter_profile_availability_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiter_profiles');
    }
};
