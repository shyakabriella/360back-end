<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('outlet_id');

            $table->string('name', 150);

            $table->string('code', 30);

            $table->string('type', 30)
                ->default('general');

            $table->text('description')->nullable();

            $table->string('status', 20)
                ->default('draft');

            $table->unsignedInteger('sort_order')
                ->default(0);

            $table->timestamp('published_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['outlet_id', 'code']);

            $table->unique([
                'hotel_id',
                'outlet_id',
                'id',
            ]);

            $table->foreign(['hotel_id', 'outlet_id'])
                ->references(['hotel_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();

            $table->index(['outlet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};
