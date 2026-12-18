<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apartment_units', function (Blueprint $table) {
            $table->unique(
                ['organization_id', 'hotel_id', 'id'],
                'availability_unit_scope'
            );
        });

        Schema::create('apartment_availability_blocks', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('hotel_id');
            $table->unsignedBigInteger('apartment_unit_id');

            $table->string('title', 200);

            $table->enum('block_type', [
                'maintenance',
                'renovation',
                'owner_use',
                'administrative',
                'other',
            ]);

            $table->date('start_date');
            $table->date('end_date');

            $table->enum('status', [
                'active',
                'cancelled',
            ])->default('active');

            $table->text('reason');
            $table->text('internal_notes')->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('cancelled_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();

            $table->timestamps();

            $table->foreign(
                [
                    'organization_id',
                    'hotel_id',
                    'apartment_unit_id',
                ],
                'availability_unit_fk'
            )->references([
                'organization_id',
                'hotel_id',
                'id',
            ])->on('apartment_units')
                ->restrictOnDelete();

            $table->index(
                [
                    'apartment_unit_id',
                    'status',
                    'start_date',
                    'end_date',
                ],
                'availability_conflict_idx'
            );

            $table->index(
                [
                    'organization_id',
                    'hotel_id',
                    'status',
                    'start_date',
                    'end_date',
                ],
                'availability_calendar_idx'
            );
        });

        Schema::create('apartment_availability_histories', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('availability_block_id')
                ->constrained('apartment_availability_blocks')
                ->restrictOnDelete();

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action', 60);

            $table->json('previous_values')->nullable();
            $table->json('new_values')->nullable();

            $table->text('reason')->nullable();

            $table->timestamps();

            $table->index(
                ['availability_block_id', 'created_at'],
                'availability_history_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_availability_histories');

        Schema::dropIfExists('apartment_availability_blocks');

        Schema::table('apartment_units', function (Blueprint $table) {
            $table->dropUnique('availability_unit_scope');
        });
    }
};
