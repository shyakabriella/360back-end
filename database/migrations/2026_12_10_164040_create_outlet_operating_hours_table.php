<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_operating_hours', function (Blueprint $table) {
            $table->id();

            $table->foreignId('outlet_id')
                ->constrained('outlets')
                ->cascadeOnDelete();

            $table->unsignedTinyInteger('day_of_week');

            $table->boolean('is_closed')->default(false);

            $table->boolean('is_open_24_hours')->default(false);

            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();

            $table->timestamps();

            $table->unique(['outlet_id', 'day_of_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_operating_hours');
    }
};
