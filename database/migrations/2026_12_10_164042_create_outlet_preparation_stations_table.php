<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_preparation_stations', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_id');

            $table->foreignId('department_id')
                ->nullable();

            $table->string('name', 150);
            $table->string('code', 30);
            $table->string('type', 30);

            $table->text('description')->nullable();

            $table->string('status', 20)
                ->default('active');

            $table->unsignedInteger('default_preparation_minutes')
                ->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['outlet_id', 'code']);

            $table->foreign(['hotel_id', 'outlet_id'])
                ->references(['hotel_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();

            $table->foreign(['hotel_id', 'department_id'])
                ->references(['hotel_id', 'id'])
                ->on('departments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_preparation_stations');
    }
};
