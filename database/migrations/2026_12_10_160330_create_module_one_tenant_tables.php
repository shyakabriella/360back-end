<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->enum('type', ['independent', 'group']);
            $table->string('legal_name')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website', 2048)->nullable();
            $table->char('country', 2)->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->timestamps();
        });

        Schema::create('hotels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->enum('business_type', ['hotel', 'restaurant', 'bar', 'resort']);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website', 2048)->nullable();
            $table->string('logo_url', 2048)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('province')->nullable();
            $table->string('district')->nullable();
            $table->string('sector')->nullable();
            $table->string('address', 500)->nullable();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'id']);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hotel_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->unique()->constrained()->restrictOnDelete();
            $table->char('currency', 3)->default('RWF');
            $table->string('timezone', 64)->default('Africa/Kigali');
            $table->string('language', 16)->default('en');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('service_charge_rate', 5, 2)->default(0);
            $table->json('operations')->nullable();
            $table->timestamps();
        });

        Schema::create('organization_memberships', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->unique(['organization_id', 'user_id'], 'organization_member_identity');
            $table->timestamps();
        });

        Schema::create('hotel_memberships', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('organization_id');
            $table->foreignId('hotel_id');
            $table->foreignId('user_id');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->unique(['organization_id', 'hotel_id', 'user_id'], 'hotel_member_identity');
            $table->index('hotel_id');
            $table->foreign(['organization_id', 'hotel_id'], 'hotel_member_property')
                ->references(['organization_id', 'id'])->on('hotels')->restrictOnDelete();
            $table->foreign(['organization_id', 'user_id'], 'hotel_member_organization')
                ->references(['organization_id', 'user_id'])->on('organization_memberships')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('module_one_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->ulid('subject')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at');
            $table->index(['subject', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['module_one_audits', 'hotel_memberships', 'organization_memberships', 'hotel_settings', 'hotels', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
