<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet_preparation_stations', function (Blueprint $table): void {
            $table->unique(['hotel_id', 'outlet_id', 'id'], 'service_time_station_scope');
        });

        Schema::create('service_time_targets', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('hotel_id')->nullable()->constrained()->restrictOnDelete();
            $this->scope($table, true);
            $table->string('measurement_type', 64);
            $table->string('category', 40)->default('*');
            $table->unsignedInteger('duration_seconds');
            $table->boolean('active');
            $table->dateTime('effective_at');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->index(['hotel_id', 'measurement_type', 'effective_at'], 'st_target_lookup');
        });

        Schema::create('service_time_measurements', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $this->scope($table, false);
            $table->string('source', 32);
            $table->ulid('subject_public_id');
            $table->unsignedBigInteger('source_history_id')->nullable();
            $table->string('measurement_type', 64);
            $table->string('category', 40);
            $table->foreignId('employee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('target_id')->nullable()->constrained('service_time_targets')->restrictOnDelete();
            $table->string('target_policy', 32)->nullable();
            $table->unsignedInteger('target_seconds')->nullable();
            $table->unsignedBigInteger('estimate_seconds')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->boolean('live_capture')->default(false);
            $table->dateTime('deadline_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->unsignedBigInteger('gross_seconds')->nullable();
            $table->unsignedBigInteger('net_seconds')->nullable();
            $table->unsignedBigInteger('paused_seconds')->default(0);
            $table->unsignedBigInteger('delay_seconds')->nullable();
            $table->string('status', 16);
            $table->string('data_quality', 24);
            $table->string('terminal_reason', 24)->nullable();
            $table->string('delay_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['source', 'subject_public_id', 'measurement_type'], 'st_measurement_identity');
            $table->index(['hotel_id', 'outlet_id', 'started_at', 'id'], 'st_report_range');
            $table->index(['hotel_id', 'outlet_id', 'employee_id', 'started_at'], 'st_employee_range');
            $table->index(['status', 'deadline_at', 'id'], 'st_monitor_due');
        });

        $invalidTarget = <<<'SQL'
            NEW.duration_seconds NOT BETWEEN 1 AND 604800
            OR (NEW.hotel_id IS NULL AND (NEW.outlet_id IS NOT NULL OR NEW.department_id IS NOT NULL OR NEW.station_id IS NOT NULL))
            OR (NEW.station_id IS NOT NULL AND NEW.outlet_id IS NULL)
            OR (NEW.department_id IS NOT NULL AND NEW.outlet_id IS NOT NULL)
            SQL;
        $foreignSnapshot = <<<'SQL'
            NEW.target_id IS NOT NULL AND NOT EXISTS (
                SELECT 1 FROM service_time_targets AS target
                WHERE target.id = NEW.target_id AND target.measurement_type = NEW.measurement_type
                    AND target.duration_seconds = NEW.target_seconds
                    AND (target.hotel_id IS NULL OR target.hotel_id = NEW.hotel_id)
                    AND (target.outlet_id IS NULL OR target.outlet_id = NEW.outlet_id)
                    AND (target.department_id IS NULL OR target.department_id = NEW.department_id)
                    AND (target.station_id IS NULL OR target.station_id = NEW.station_id)
                    AND (target.category = '*' OR target.category = NEW.category)
            )
            SQL;
        foreach (['INSERT', 'UPDATE'] as $event) {
            $this->guard('targets', $event, $invalidTarget);
            $this->guard('measurements', $event, $foreignSnapshot);
        }

        Schema::create('service_time_breaches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('measurement_id')->unique()->constrained('service_time_measurements')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->dateTime('detected_at');
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedBigInteger('delay_seconds');
        });

        Schema::create('service_time_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('measurement_id')->constrained('service_time_measurements')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event', 32);
            $table->json('details');
            $table->dateTime('created_at');
            $table->index(['measurement_id', 'id'], 'st_history_order');
        });

        Schema::create('service_time_source_events', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->unsignedBigInteger('history_id');
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('available_at');
            $table->unsignedInteger('attempts')->default(0);
            $table->unique(['source', 'history_id'], 'st_event_identity');
            $table->index(['processed_at', 'available_at', 'id'], 'st_event_pending');
        });
    }

    private function scope(Blueprint $table, bool $nullableOutlet): void
    {
        $table->foreignId('outlet_id')->nullable($nullableOutlet);
        $table->foreignId('department_id')->nullable();
        $table->foreignId('station_id')->nullable();
        $table->foreign(['hotel_id', 'outlet_id'])->references(['hotel_id', 'id'])->on('outlets')->restrictOnDelete();
        $table->foreign(['hotel_id', 'department_id'])->references(['hotel_id', 'id'])->on('departments')->restrictOnDelete();
        $table->foreign(['hotel_id', 'outlet_id', 'station_id'])->references(['hotel_id', 'outlet_id', 'id'])
            ->on('outlet_preparation_stations')->restrictOnDelete();
    }

    private function guard(string $table, string $event, string $invalid): void
    {
        $name = 'st_'.$table.'_'.strtolower($event);
        $message = 'Invalid service timing scope or target';
        $condition = str_replace("\n", ' ', $invalid);
        $body = match (DB::getDriverName()) {
            'sqlite' => "WHEN {$condition} BEGIN SELECT RAISE(ABORT, '{$message}'); END",
            'mysql', 'mariadb' => "FOR EACH ROW BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END",
            default => throw new RuntimeException('Unsupported service timing database driver.'),
        };

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON service_time_{$table} {$body}");
    }

    public function down(): void
    {
        foreach (['source_events', 'histories', 'breaches', 'measurements', 'targets'] as $table) {
            Schema::dropIfExists('service_time_'.$table);
        }
        Schema::table('outlet_preparation_stations', function (Blueprint $table): void {
            $table->dropUnique('service_time_station_scope');
        });
    }
};
