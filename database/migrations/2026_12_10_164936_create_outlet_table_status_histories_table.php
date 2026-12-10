<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'outlet_table_status_histories',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('outlet_table_id')
                    ->constrained('outlet_tables')
                    ->restrictOnDelete();

                $table->foreignId('changed_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->string('previous_status', 30);
                $table->string('new_status', 30);

                $table->string('change_type', 30);

                $table->text('reason')->nullable();

                $table->timestamp('created_at')
                    ->useCurrent();

                $table->index([
                    'outlet_table_id',
                    'created_at',
                ]);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'outlet_table_status_histories'
        );
    }
};
