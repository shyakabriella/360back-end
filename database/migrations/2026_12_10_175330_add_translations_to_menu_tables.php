<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'menus',
            'menu_categories',
            'menu_items',
            'menu_item_variants',
            'menu_modifier_groups',
            'menu_modifiers',
        ] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('translations')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'menus',
            'menu_categories',
            'menu_items',
            'menu_item_variants',
            'menu_modifier_groups',
            'menu_modifiers',
        ] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('translations');
            });
        }
    }
};
