<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apartment_rates', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('hotel_id')->constrained();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('apartment_category_id')->nullable()->constrained();
            $t->foreignId('apartment_unit_id')->nullable()->constrained();
            $t->string('name', 120);
            $t->string('kind', 16);
            $t->string('period', 10);
            $t->char('currency', 3);
            $t->unsignedBigInteger('amount_minor');
            $t->unsignedSmallInteger('minimum_nights');
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->boolean('active');
            $t->timestamps();
            $t->index(['hotel_id', 'active', 'currency', 'period', 'kind'], 'apt_rate_lookup');
        });
        Schema::create('apartment_rate_histories', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('apartment_rate_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 20);
            $t->json('before')->nullable();
            $t->json('after');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_rate_histories');
        Schema::dropIfExists('apartment_rates');
    }
};
