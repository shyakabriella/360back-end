<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('table_qr_code_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('table_qr_code_id')
                ->constrained('table_qr_codes')
                ->restrictOnDelete();

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action', 30);

            $table->unsignedInteger('version');

            $table->text('reason')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index([
                'table_qr_code_id',
                'created_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_qr_code_histories');
    }
};
