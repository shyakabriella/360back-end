<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_profiles', function (Blueprint $table) {
            $table->id();

            $table->foreignId('organization_id')
                ->unique()
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->ulid('public_id')->unique();

            $table->string('business_reference', 40)->unique();
            $table->string('business_type', 50);
            $table->string('structure', 30)->default('single_location');

            $table->string('display_name', 150);
            $table->string('legal_name', 150)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('tax_number', 100)->nullable();

            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->text('address')->nullable();

            $table->string('country', 2)->default('RW');
            $table->string('timezone', 100)->default('Africa/Kigali');
            $table->string('currency', 3)->default('RWF');
            $table->string('language', 10)->default('en');

            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();

            $table->string('primary_color', 7)->default('#575bd5');
            $table->string('secondary_color', 7)->nullable();

            $table->string('onboarding_status', 30)
                ->default('pending');

            $table->unsignedTinyInteger('onboarding_step')
                ->default(1);

            $table->timestamp('onboarding_completed_at')->nullable();

            $table->timestamps();

            $table->index('business_type');
            $table->index('onboarding_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_profiles');
    }
};
