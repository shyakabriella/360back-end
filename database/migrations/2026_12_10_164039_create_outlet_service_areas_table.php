<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlet_service_areas', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('outlet_id')
                ->constrained('outlets')
                ->restrictOnDelete();

            $table->string('name', 150);
            $table->string('code', 30);
            $table->string('type', 30);

            $table->text('description')->nullable();

            $table->unsignedInteger('capacity')->nullable();

            $table->string('status', 20)
                ->default('active');

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['outlet_id', 'code']);
            $table->unique(['outlet_id', 'id']);
            $table->index(['outlet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlet_service_areas');
    }
};
