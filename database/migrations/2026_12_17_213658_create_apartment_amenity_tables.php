<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['amenity_groups', 'apartment_amenities'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table): void {
                $t->id();
                $t->ulid('public_id')->unique();
                $t->foreignId('hotel_id')->constrained();
                $t->foreignId('organization_id')->constrained();
                $t->string('name', 120);
                $t->unique(['hotel_id', 'name']);
                $t->text('description')->nullable();
                $t->unsignedInteger('display_order')->default(0);
                if ($table === 'apartment_amenities') {
                    $t->foreignId('amenity_group_id')->constrained();
                    $t->string('icon', 40);
                    foreach (['active', 'featured', 'published', 'paid'] as $field) {
                        $t->boolean($field)->default(false);
                    }
                    $t->decimal('price', 12, 2)->nullable();
                    $t->char('currency', 3)->nullable();
                    $t->string('frequency', 24)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::create('amenity_assignments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('apartment_amenity_id')->constrained();
            $t->string('scope', 10);
            $t->ulid('target');
            $t->boolean('included');
            $t->unique(['apartment_amenity_id', 'scope', 'target'], 'amenity_scope_unique');
            $t->timestamps();
        });
        Schema::create('amenity_histories', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('hotel_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->ulid('subject');
            $t->index(['hotel_id', 'subject']);
            $t->string('action', 40);
            $t->json('before')->nullable();
            $t->json('after');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['amenity_histories', 'amenity_assignments', 'apartment_amenities', 'amenity_groups'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
