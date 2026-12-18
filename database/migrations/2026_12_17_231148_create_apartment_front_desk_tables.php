<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apartment_stays', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('hotel_id')->constrained();
            $t->foreignId('reservation_unit_id')->unique()->constrained();
            $t->foreignId('active_unit_id')->nullable()->unique()->constrained('apartment_units');
            $t->date('start_date');
            $t->date('end_date');
            $t->dateTime('arrived_at');
            $t->dateTime('expected_at');
            $t->dateTime('departed_at')->nullable();
            $t->text('identity');
            $t->text('document')->nullable();
            $t->longText('companions');
            $t->longText('registration');
            $t->longText('inspection')->nullable();
            $t->json('extensions');
            $t->longText('charges');
            $t->timestamps();
            $t->index(['hotel_id', 'expected_at']);
        });
        Schema::create('stay_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('apartment_stay_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 32);
            $t->longText('details');
            $t->timestamps();
        });
        Schema::create('unit_cleanings', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('hotel_id')->constrained();
            $t->foreignId('apartment_stay_id')->constrained();
            $t->foreignId('apartment_unit_id')->constrained();
            $t->dateTime('completed_at')->nullable();
            $t->timestamps();
            $t->index(['apartment_unit_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        foreach (['unit_cleanings', 'stay_events', 'apartment_stays'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
