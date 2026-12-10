<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_tables', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_id');

            $table->foreignId('service_area_id')->nullable();

            $table->string('name', 100);
            $table->string('code', 30);

            $table->unsignedSmallInteger('capacity')
                ->default(4);

            $table->string('shape', 20)
                ->default('square');

            $table->string('status', 20)
                ->default('active');

            $table->string('service_status', 30)
                ->default('available');

            $table->boolean('qr_ordering_enabled')
                ->default(true);

            $table->unsignedInteger('sort_order')
                ->default(0);

            $table->unsignedInteger('position_x')->nullable();
            $table->unsignedInteger('position_y')->nullable();

            $table->text('description')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['outlet_id', 'code']);

            $table->unique(['hotel_id', 'id']);

            $table->unique(['outlet_id', 'id']);

            $table->index([
                'outlet_id',
                'status',
                'service_status',
            ]);

            $table->foreign(['hotel_id', 'outlet_id'])
                ->references(['hotel_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();

            $table->foreign([
                'outlet_id',
                'service_area_id',
            ])
                ->references(['outlet_id', 'id'])
                ->on('outlet_service_areas')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_tables');
    }
};
