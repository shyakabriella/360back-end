<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_settings', function (Blueprint $table): void {
            $table->json('configuration')->nullable();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->foreignId('selected_hotel_id')->nullable()->constrained('hotels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('selected_hotel_id');
        });

        Schema::table('hotel_settings', function (Blueprint $table): void {
            $table->dropColumn('configuration');
        });
    }
};
