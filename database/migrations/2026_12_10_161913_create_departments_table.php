<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('department_template_id')
                ->nullable()
                ->constrained('department_templates')
                ->nullOnDelete();

            $table->foreignId('parent_id')
                ->nullable();

            $table->string('name', 150);
            $table->string('code', 30);
            $table->string('slug', 150);
            $table->text('description')->nullable();

            $table->string('status', 20)
                ->default('active')
                ->index();

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['hotel_id', 'code']);
            $table->unique(['hotel_id', 'slug']);
            $table->unique(['hotel_id', 'id']);

            $table->index(['hotel_id', 'status']);

            $table->foreign(['hotel_id', 'parent_id'])
                ->references(['hotel_id', 'id'])
                ->on('departments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
