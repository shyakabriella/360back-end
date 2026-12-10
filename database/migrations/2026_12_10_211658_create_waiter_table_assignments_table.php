<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waiter_table_assignments', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('outlet_id');

            $table->foreignId('outlet_table_id');

            $table->foreignId('waiter_profile_id');

            $table->string('assignment_type', 20)
                ->default('primary');

            $table->string('assignment_source', 20)
                ->default('manual');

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

            $table->timestamp('ended_at')->nullable();

            $table->text('assignment_reason')->nullable();

            $table->text('end_reason')->nullable();

            $table->timestamps();

            $table->foreign(
                ['outlet_id', 'outlet_table_id'],
                'waiter_assignment_outlet_table_fk'
            )
                ->references(['outlet_id', 'id'])
                ->on('outlet_tables')
                ->restrictOnDelete();

            $table->foreign(
                ['outlet_id', 'waiter_profile_id'],
                'waiter_assignment_outlet_profile_fk'
            )
                ->references(['outlet_id', 'id'])
                ->on('waiter_profiles')
                ->restrictOnDelete();

            $table->unique(
                [
                    'outlet_table_id',
                    'assignment_type',
                    'active_slot',
                ],
                'waiter_table_active_type_unique'
            );

            $table->unique(
                [
                    'outlet_table_id',
                    'waiter_profile_id',
                    'active_slot',
                ],
                'waiter_table_active_profile_unique'
            );

            $table->index(
                ['waiter_profile_id', 'status'],
                'waiter_table_profile_status_index'
            );

            $table->index(
                ['outlet_id', 'status'],
                'waiter_table_outlet_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'waiter_table_assignments'
        );
    }
};
