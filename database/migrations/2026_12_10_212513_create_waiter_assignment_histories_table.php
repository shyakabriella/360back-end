<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waiter_assignment_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('hotel_id');

            $table->foreignId('outlet_id');

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('actor_type', 20);

            $table->string('event', 60);

            $table->string('subject_type', 30);

            $table->ulid('subject_public_id');

            $table->json('details')->nullable();

            $table->text('reason')->nullable();

            $table->timestamp('created_at')
                ->useCurrent();

            $table->foreign(
                ['hotel_id', 'outlet_id'],
                'waiter_history_hotel_outlet_fk'
            )
                ->references(['hotel_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();

            $table->index(
                ['outlet_id', 'created_at'],
                'waiter_history_outlet_time_index'
            );

            $table->index(
                ['subject_type', 'subject_public_id'],
                'waiter_history_subject_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiter_assignment_histories');
    }
};
