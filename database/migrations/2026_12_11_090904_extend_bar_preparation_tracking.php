<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONDITIONS = [
        'bar_ticket_items' => "NEW.quantity >= 1 AND NEW.cancelled_quantity BETWEEN 0 AND NEW.quantity AND NEW.disposed_quantity BETWEEN 0 AND NEW.ready_quantity AND NEW.ready_quantity - NEW.disposed_quantity BETWEEN NEW.collected_quantity AND NEW.quantity - NEW.cancelled_quantity AND NEW.collected_quantity >= 0 AND NEW.status IN ('pending','preparing','partially_ready','ready','collected','cancelled','rejected') AND (NEW.fulfillment_method IS NULL OR NEW.fulfillment_method IN ('direct_stock','fresh_preparation','recipe_based'))",
        'bar_tickets' => "NEW.status IN ('pending','accepted','preparing','partially_ready','ready','collected','cancelled','rejected') AND NEW.priority IN ('normal','high','urgent')",
        'bar_staff_assignments' => "(NEW.status = 'active' AND NEW.active_slot IS NOT NULL AND NEW.active_slot = 1 AND NEW.ended_at IS NULL) OR (NEW.status = 'ended' AND NEW.active_slot IS NULL AND NEW.ended_at IS NOT NULL)",
        'bar_station_profiles' => "NEW.status IN ('active','inactive') AND NEW.operational_status IN ('open','busy','paused','closed') AND (NEW.status = 'active' OR NEW.operational_status = 'closed') AND NEW.maximum_concurrent_tickets BETWEEN 1 AND 200 AND NEW.default_preparation_minutes BETWEEN 1 AND 120",
    ];

    public function up(): void
    {
        Schema::table('bar_ticket_items', function (Blueprint $table): void {
            $table->string('fulfillment_method', 30)->nullable();
            $table->json('preparation_snapshot')->nullable();
            $table->unsignedInteger('disposed_quantity')->default(0);
        });

        Schema::table('bar_tickets', function (Blueprint $table): void {
            $table->unsignedSmallInteger('original_estimate_minutes')->nullable();
            $table->timestamp('original_estimated_ready_at')->nullable();
        });

        DB::table('bar_tickets')->whereNotNull('accepted_at')->update([
            'original_estimate_minutes' => DB::raw('estimated_preparation_minutes'),
            'original_estimated_ready_at' => DB::raw('estimated_ready_at'),
        ]);

        Schema::table('bar_ticket_histories', function (Blueprint $table): void {
            $table->ulid('operation_id')->nullable()->unique('bar_history_operation_unique');
        });

        Schema::create('bar_operational_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bar_station_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 60);
            $table->ulid('subject_public_id');
            $table->json('previous')->nullable();
            $table->json('current')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
            $table->index(['bar_station_profile_id', 'created_at'], 'bar_operations_profile_time_idx');
        });

        foreach (self::CONDITIONS as $table => $condition) {
            foreach (['INSERT', 'UPDATE'] as $action) {
                $name = $table.'_'.strtolower($action).'_integrity';
                $body = DB::getDriverName() === 'sqlite'
                    ? "WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, 'Invalid bar record'); END"
                    : "FOR EACH ROW BEGIN IF NOT ({$condition}) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid bar record'; END IF; END";
                DB::unprepared("CREATE TRIGGER {$name} BEFORE {$action} ON {$table} {$body}");
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::CONDITIONS) as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_insert_integrity");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_update_integrity");
        }

        Schema::dropIfExists('bar_operational_histories');
        Schema::table('bar_ticket_histories', function (Blueprint $table): void {
            $table->dropUnique('bar_history_operation_unique');
            $table->dropColumn('operation_id');
        });
        Schema::table('bar_tickets', fn (Blueprint $table) => $table->dropColumn(['original_estimate_minutes', 'original_estimated_ready_at']));
        Schema::table('bar_ticket_items', fn (Blueprint $table) => $table->dropColumn(['fulfillment_method', 'preparation_snapshot', 'disposed_quantity']));
    }
};
