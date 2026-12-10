<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_modifier_groups', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('menu_id')
                ->constrained('menus')
                ->restrictOnDelete();

            $table->string('name', 100);
            $table->string('code', 30);

            $table->string('selection_type', 20)
                ->default('multiple');

            $table->unsignedSmallInteger('minimum_selections')
                ->default(0);

            $table->unsignedSmallInteger('maximum_selections')
                ->default(1);

            $table->string('status', 20)->default('active');

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['menu_id', 'code']);
            $table->unique(['menu_id', 'id']);
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->unique(
                ['menu_id', 'id'],
                'menu_items_menu_id_id_unique'
            );
        });

        Schema::create('menu_item_modifier_groups', function (Blueprint $table) {
            $table->id();

            $table->foreignId('menu_id');
            $table->foreignId('menu_item_id');
            $table->foreignId('menu_modifier_group_id');

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->unique(
                ['menu_item_id', 'menu_modifier_group_id'],
                'menu_item_modifier_group_unique'
            );

            $table->foreign(
                ['menu_id', 'menu_item_id'],
                'modifier_item_menu_foreign'
            )
                ->references(['menu_id', 'id'])
                ->on('menu_items')
                ->restrictOnDelete();

            $table->foreign(
                ['menu_id', 'menu_modifier_group_id'],
                'modifier_group_menu_foreign'
            )
                ->references(['menu_id', 'id'])
                ->on('menu_modifier_groups')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_modifier_groups');

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropUnique('menu_items_menu_id_id_unique');
        });

        Schema::dropIfExists('menu_modifier_groups');
    }
};
