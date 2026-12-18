<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apartment_categories', function (Blueprint $table) {
            $table->unique(
                ['organization_id', 'hotel_id', 'id'],
                'apt_category_unit_scope'
            );
        });

        Schema::create('apartment_units', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('organization_id');
            $table->foreignId('hotel_id');
            $table->foreignId('apartment_category_id');

            $table->string('unit_code', 32);
            $table->string('unit_number', 50);
            $table->string('name')->nullable();

            $table->string('building', 100)->nullable();
            $table->string('floor', 100)->nullable();

            $table->unsignedSmallInteger('max_guests')->nullable();

            $table->decimal('size_sqm', 9, 2)->nullable();

            $table->enum('furnishing', [
                'furnished',
                'semi_furnished',
                'unfurnished',
            ])->nullable();

            $table->enum('operational_status', [
                'active',
                'maintenance',
                'out_of_service',
                'inactive',
            ])->default('active');

            $table->text('description')->nullable();
            $table->text('internal_notes')->nullable();

            $table->unsignedInteger('display_order')->default(0);

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->foreign(
                ['organization_id', 'hotel_id'],
                'apt_unit_property_fk'
            )->references(['organization_id', 'id'])
                ->on('hotels')
                ->restrictOnDelete();

            $table->foreign(
                [
                    'organization_id',
                    'hotel_id',
                    'apartment_category_id',
                ],
                'apt_unit_category_fk'
            )->references([
                'organization_id',
                'hotel_id',
                'id',
            ])->on('apartment_categories')
                ->restrictOnDelete();

            $table->unique(
                ['hotel_id', 'unit_code'],
                'apt_unit_unique_code'
            );

            $table->unique(
                ['hotel_id', 'unit_number'],
                'apt_unit_unique_number'
            );

            $table->index(
                ['hotel_id', 'operational_status'],
                'apt_unit_status_index'
            );

            $table->index(
                ['hotel_id', 'apartment_category_id'],
                'apt_unit_category_index'
            );

            $table->index(
                ['hotel_id', 'display_order'],
                'apt_unit_display_index'
            );
        });

        Schema::create('apartment_unit_histories', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('apartment_unit_id')
                ->constrained('apartment_units')
                ->restrictOnDelete();

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action', 60);

            $table->string('previous_status', 40)->nullable();
            $table->string('new_status', 40)->nullable();

            $table->json('changes')->nullable();

            $table->text('reason')->nullable();

            $table->timestamps();

            $table->index(
                ['apartment_unit_id', 'created_at'],
                'apt_unit_history_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_unit_histories');
        Schema::dropIfExists('apartment_units');

        Schema::table('apartment_categories', function (Blueprint $table) {
            $table->dropUnique('apt_category_unit_scope');
        });
    }
};
