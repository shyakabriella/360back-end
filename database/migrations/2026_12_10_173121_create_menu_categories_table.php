<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('menu_id')
                ->constrained('menus')
                ->restrictOnDelete();

            $table->string('name', 150);

            $table->string('code', 30);

            $table->text('description')->nullable();

            $table->string('status', 20)
                ->default('active');

            $table->unsignedInteger('sort_order')
                ->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_id', 'code']);

            $table->unique(['menu_id', 'id']);

            $table->index(['menu_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_categories');
    }
};
