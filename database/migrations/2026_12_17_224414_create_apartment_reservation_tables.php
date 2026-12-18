<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_guests', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('hotel_id')->constrained();
            $t->longText('profile');
            $t->timestamps();
        });
        Schema::create('apartment_reservations', function (Blueprint $t): void {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('hotel_id')->constrained();
            $t->foreignId('organization_id')->constrained();
            $t->foreignId('reservation_guest_id')->constrained();
            $t->uuid('submission_id');
            $t->unique(['hotel_id', 'submission_id']);
            $t->string('reference', 40)->unique();
            $t->longText('guest_snapshot');
            $t->longText('special_requests')->nullable();
            $t->longText('internal_notes')->nullable();
            $t->string('source', 24);
            $t->date('start_date');
            $t->date('end_date');
            $t->unsignedSmallInteger('adults');
            $t->unsignedSmallInteger('children');
            $t->string('status', 20);
            $t->timestamp('hold_until')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->index(['hotel_id', 'status', 'hold_until'], 'reservation_expiry');
            $t->index(['hotel_id', 'start_date', 'end_date'], 'reservation_stay');
            $t->char('currency', 3);
            $t->string('period', 12);
            $t->unsignedBigInteger('calculated_minor');
            $t->unsignedBigInteger('total_minor');
            $t->text('override_reason')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('payment_status', 24)->nullable();
            $t->timestamps();
        });
        Schema::create('reservation_units', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('apartment_reservation_id')->constrained();
            $t->foreignId('apartment_unit_id')->constrained();
            $t->unique(['apartment_unit_id', 'apartment_reservation_id'], 'reservation_unit_unique');
            $t->json('quote');
            $t->timestamps();
        });
        Schema::create('reservation_histories', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('apartment_reservation_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 24);
            $t->text('reason')->nullable();
            $t->longText('snapshot');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['reservation_histories', 'reservation_units', 'apartment_reservations', 'reservation_guests'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
