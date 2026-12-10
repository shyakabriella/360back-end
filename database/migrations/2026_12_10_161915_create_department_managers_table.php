<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_managers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('department_id');

            $table->foreignId('user_id');

            $table->foreignId('assigned_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('status', 20)
                ->default('active');

            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('ended_at')->nullable();

            $table->timestamps();

            $table->unique(['department_id', 'user_id']);

            $table->foreign(['department_id', 'user_id'])
                ->references(['department_id', 'user_id'])
                ->on('department_memberships')
                ->restrictOnDelete();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_managers');
    }
};
