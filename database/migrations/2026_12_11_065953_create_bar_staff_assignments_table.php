<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bar_staff_assignments', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('bar_station_profile_id')
                ->constrained('bar_station_profiles')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('assignment_role', 30);

            $table->string('status', 20)
                ->default('active');

            $table->unsignedTinyInteger('active_slot')
                ->nullable();

            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('ended_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('assigned_at');

            $table->timestamp('ended_at')
                ->nullable();

            $table->text('assignment_reason')
                ->nullable();

            $table->text('end_reason')
                ->nullable();

            $table->timestamps();

            $table->unique(
                [
                    'bar_station_profile_id',
                    'user_id',
                    'active_slot',
                ],
                'bar_staff_active_assignment_unique'
            );

            $table->index(
                ['user_id', 'status'],
                'bar_staff_user_status_index'
            );

            $table->index(
                [
                    'bar_station_profile_id',
                    'assignment_role',
                    'status',
                ],
                'bar_staff_role_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_staff_assignments');
    }
};
