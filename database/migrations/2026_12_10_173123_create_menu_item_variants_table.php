<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_item_variants', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('menu_item_id')
                ->constrained('menu_items')
                ->restrictOnDelete();

            $table->string('name', 100);

            $table->string('code', 30);

            $table->decimal('price', 15, 2);

            $table->string('status', 20)
                ->default('active');

            $table->boolean('is_available')
                ->default(true);

            $table->unsignedInteger('sort_order')
                ->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_item_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_variants');
    }
};
