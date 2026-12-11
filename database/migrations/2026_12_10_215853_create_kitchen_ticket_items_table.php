<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kitchen_ticket_items', function (Blueprint $table) {
            $table->id();

            $table->ulid('public_id')->unique();

            $table->foreignId('kitchen_ticket_id')
                ->constrained('kitchen_tickets')
                ->restrictOnDelete();

            $table->ulid('order_item_public_id')->unique();

            $table->string('product_name_snapshot', 150);

            $table->string('variant_name_snapshot', 150)
                ->nullable();

            $table->json('modifiers_snapshot')->nullable();

            $table->unsignedInteger('quantity');

            $table->unsignedInteger('ready_quantity')
                ->default(0);

            $table->unsignedInteger('collected_quantity')
                ->default(0);

            $table->unsignedInteger('cancelled_quantity')
                ->default(0);

            $table->string('status', 30)
                ->default('pending');

            $table->text('preparation_note')->nullable();

            $table->timestamp('preparation_started_at')
                ->nullable();

            $table->timestamp('ready_at')->nullable();

            $table->timestamp('collected_at')->nullable();

            $table->timestamps();

            $table->index([
                'kitchen_ticket_id',
                'status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kitchen_ticket_items');
    }
};
