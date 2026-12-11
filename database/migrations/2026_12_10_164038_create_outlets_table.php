<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('hotel_id')
                ->constrained('hotels')
                ->restrictOnDelete();

            $table->foreignId('department_id')->nullable();

            $table->string('name', 150);
            $table->string('code', 30);
            $table->string('slug', 150);

            $table->string('type', 30)->index();

            $table->text('description')->nullable();

            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();

            $table->unsignedInteger('seating_capacity')
                ->nullable();

            $table->string('status', 20)
                ->default('active');

            $table->string('operational_status', 20)
                ->default('closed');

            $table->boolean('dine_in_enabled')->default(true);
            $table->boolean('takeaway_enabled')->default(false);
            $table->boolean('delivery_enabled')->default(false);
            $table->boolean('qr_ordering_enabled')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['hotel_id', 'code']);
            $table->unique(['hotel_id', 'slug']);
            $table->unique(['hotel_id', 'id']);

            $table->index(['hotel_id', 'status']);

            $table->foreign(['hotel_id', 'department_id'])
                ->references(['hotel_id', 'id'])
                ->on('departments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlets');
    }
};
