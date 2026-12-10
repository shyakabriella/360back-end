<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_sessions', function (Blueprint $table) {
            $table->unique(
                ['outlet_id', 'id'],
                'waiter_customer_session_outlet_unique'
            );
        });

        Schema::create('waiter_session_assignments', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('outlet_id');

            $table->foreignId('customer_session_id');

            $table->foreignId('waiter_profile_id');

            $table->string('assignment_source', 30);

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
                ['outlet_id', 'customer_session_id'],
                'waiter_session_outlet_fk'
            )
                ->references(['outlet_id', 'id'])
                ->on('customer_sessions')
                ->restrictOnDelete();

            $table->foreign(
                ['outlet_id', 'waiter_profile_id'],
                'waiter_session_profile_fk'
            )
                ->references(['outlet_id', 'id'])
                ->on('waiter_profiles')
                ->restrictOnDelete();

            $table->unique(
                ['customer_session_id', 'active_slot'],
                'waiter_session_active_unique'
            );

            $table->unique(
                ['customer_session_id', 'id'],
                'waiter_session_assignment_context_unique'
            );

            $table->index(
                ['waiter_profile_id', 'status'],
                'waiter_session_workload_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiter_session_assignments');

        Schema::table('customer_sessions', function (Blueprint $table) {
            $table->dropUnique(
                'waiter_customer_session_outlet_unique'
            );
        });
    }
};
