<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_id');

            $table->foreignId('menu_id');

            $table->foreignId('menu_category_id');

            $table->foreignId('preparation_station_id')
                ->constrained('outlet_preparation_stations')
                ->restrictOnDelete();

            $table->string('name', 150);

            $table->string('code', 40);

            $table->text('description')->nullable();

            $table->string('item_type', 30);

            $table->decimal('price', 15, 2);

            $table->string('status', 20)
                ->default('active');

            $table->string('availability_status', 30)
                ->default('available');

            $table->boolean('is_featured')->default(false);

            $table->boolean('is_vegetarian')->default(false);

            $table->boolean('is_vegan')->default(false);

            $table->boolean('contains_alcohol')->default(false);

            $table->json('allergens')->nullable();

            $table->unsignedInteger('preparation_minutes')
                ->nullable();

            $table->unsignedInteger('sort_order')
                ->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_id', 'code']);

            $table->foreign([
                'hotel_id',
                'outlet_id',
                'menu_id',
            ])
                ->references([
                    'hotel_id',
                    'outlet_id',
                    'id',
                ])
                ->on('menus')
                ->restrictOnDelete();

            $table->foreign([
                'menu_id',
                'menu_category_id',
            ])
                ->references(['menu_id', 'id'])
                ->on('menu_categories')
                ->restrictOnDelete();

            $table->index([
                'outlet_id',
                'status',
                'availability_status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
