<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_option_price_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('menu_id')
                ->constrained('menus')
                ->restrictOnDelete();

            $table->foreignId('menu_item_variant_id')
                ->nullable()
                ->constrained('menu_item_variants')
                ->restrictOnDelete();

            $table->foreignId('menu_modifier_id')
                ->nullable()
                ->constrained('menu_modifiers')
                ->restrictOnDelete();

            $table->foreignId('changed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('option_type', 20);

            $table->decimal('previous_price', 15, 2);
            $table->decimal('new_price', 15, 2);

            $table->string('currency', 3);

            $table->text('reason');

            $table->timestamp('created_at')->useCurrent();

            $table->index(['menu_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_option_price_histories');
    }
};
