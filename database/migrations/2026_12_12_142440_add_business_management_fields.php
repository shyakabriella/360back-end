<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->foreignId('owner_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('invitation_status', 40)
                ->default('not_sent');

            $table->unsignedInteger('invitation_attempts')
                ->default(0);

            $table->timestamp('invitation_last_attempt_at')
                ->nullable();

            $table->timestamp('invitation_sent_at')
                ->nullable();

            $table->json('enabled_modules')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');

            $table->dropColumn([
                'invitation_status',
                'invitation_attempts',
                'invitation_last_attempt_at',
                'invitation_sent_at',
                'enabled_modules',
            ]);
        });
    }
};
