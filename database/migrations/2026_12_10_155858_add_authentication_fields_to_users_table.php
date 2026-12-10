<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)
                ->default('active')
                ->index();

            $table->timestamp('last_login_at')->nullable();

            $table->ipAddress('last_login_ip')->nullable();

            $table->timestamp('password_changed_at')->nullable();

            $table->boolean('must_change_password')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);

            $table->dropColumn([
                'status',
                'last_login_at',
                'last_login_ip',
                'password_changed_at',
                'must_change_password',
            ]);
        });
    }
};
