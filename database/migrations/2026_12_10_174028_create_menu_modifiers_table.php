<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_modifiers', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('menu_modifier_group_id')
                ->constrained('menu_modifier_groups')
                ->restrictOnDelete();

            $table->string('name', 100);
            $table->string('code', 30);

            $table->decimal('additional_price', 15, 2)
                ->default(0);

            $table->string('status', 20)->default('active');

            $table->boolean('is_available')->default(true);

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['menu_modifier_group_id', 'code'],
                'menu_modifier_group_code_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_modifiers');
    }
};
