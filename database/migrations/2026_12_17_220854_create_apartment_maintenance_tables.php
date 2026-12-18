<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_tickets', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('hotel_id')->constrained();
            $t->foreignId('apartment_unit_id')->nullable()->constrained();
            $t->foreignId('hotel_membership_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('availability_block_id')->nullable()->unique()->constrained('apartment_availability_blocks');
            $t->string('reference', 40)->unique();
            $t->string('title', 150);
            $t->text('description')->nullable();
            $t->string('common_area', 120)->nullable();
            $t->string('category', 80);
            $t->string('type', 16);
            $t->string('priority', 12);
            $t->string('status', 16);
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->boolean('blocks_unit')->default(false);
            $t->ulid('series')->nullable()->index();
            $t->string('recurrence', 12)->nullable();
            $t->string('contractor', 150)->nullable();
            $t->string('contact', 180)->nullable();
            $t->char('currency', 3);
            foreach (['estimated', 'materials', 'labour', 'other_cost'] as $name) {
                $t->decimal($name, 12, 2)->nullable();
            }
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['hotel_id', 'status', 'end_date']);
        });
        Schema::create('maintenance_histories', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('maintenance_ticket_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 30);
            $t->text('note')->nullable();
            $t->json('before')->nullable();
            $t->json('after');
            $t->timestamps();
        });
        Schema::create('maintenance_files', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('maintenance_ticket_id')->constrained();
            $t->string('name');
            $t->string('kind', 16);
            $t->string('mime', 80);
            $t->longText('content');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_files');
        Schema::dropIfExists('maintenance_histories');
        Schema::dropIfExists('maintenance_tickets');
    }
};
