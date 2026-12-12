<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_outbox', function (Blueprint $table): void {
            $table->id();
            $table->enum('source', ['service_request', 'customer_session', 'waiter_assignment', 'kitchen', 'bar', 'order']);
            $table->unsignedBigInteger('history_id');
            $table->unsignedInteger('failures')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->unique(['source', 'history_id']);
            $table->index(['processed_at', 'failed_at', 'available_at', 'id'], 'notification_outbox_due');
        });

        Schema::create('operational_notifications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('outbox_id')->unique()->constrained('notification_outbox')->restrictOnDelete();
            $table->unsignedBigInteger('hotel_id');
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('customer_session_id')->nullable();
            $table->ulid('subject_public_id');
            $table->enum('category', [
                'service_request', 'customer_session', 'waiter_assignment', 'order', 'kitchen', 'bar',
                'payment_request', 'escalation', 'management', 'system',
            ]);
            $table->string('type', 48);
            $table->enum('priority', ['low', 'normal', 'high', 'urgent']);
            $table->string('title', 80);
            $table->string('message', 180);
            $table->string('audience', 24);
            $table->boolean('actionable');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('check_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('created_at');
            $table->foreign(['hotel_id', 'outlet_id'])->references(['hotel_id', 'id'])->on('outlets')->restrictOnDelete();
            $table->foreign(['outlet_id', 'customer_session_id'])->references(['outlet_id', 'id'])->on('customer_sessions')->restrictOnDelete();
            $table->unique(['id', 'customer_session_id'], 'notification_session_reference');
            $table->index(['hotel_id', 'outlet_id', 'created_at', 'id'], 'notification_scope_created');
            $table->index(['customer_session_id', 'resolved_at']);
            $table->index(['check_at', 'id']);
            $table->unique(['hotel_id', 'outlet_id', 'id'], 'notification_scope_reference');
        });

        Schema::create('notification_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_id')->constrained('operational_notifications')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_session_id')->nullable();
            $table->unsignedBigInteger('participant_id')->nullable();
            $table->enum('status', ['pending', 'processing', 'accepted', 'failed', 'cancelled', 'expired', 'resolved'])->default('pending');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->ulid('lease_token')->nullable();
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->unsignedSmallInteger('repeat_count')->default(0);
            $table->foreign(['notification_id', 'customer_session_id'], 'notification_recipient_notification_session')
                ->references(['id', 'customer_session_id'])->on('operational_notifications')->restrictOnDelete();
            $table->foreign(['customer_session_id', 'participant_id'], 'notification_recipient_participant_session')
                ->references(['customer_session_id', 'id'])->on('customer_session_participants')->restrictOnDelete();
            $table->unique(['notification_id', 'user_id']);
            $table->unique(['notification_id', 'participant_id']);
            $table->unique(['notification_id', 'id'], 'notification_recipient_notice_reference');
            $table->index(['status', 'due_at', 'id']);
            $table->index(['status', 'lease_until', 'id']);
            $table->index(['user_id', 'read_at']);
            $table->index(['participant_id', 'read_at']);
        });

        $identity = <<<'SQL'
            (
                NEW.user_id IS NOT NULL AND NEW.participant_id IS NULL AND NEW.customer_session_id IS NULL
                AND EXISTS (
                    SELECT 1 FROM operational_notifications notice
                    JOIN outlet_memberships membership ON membership.outlet_id = notice.outlet_id
                    WHERE notice.id = NEW.notification_id AND membership.user_id = NEW.user_id
                    AND membership.status = 'active' AND membership.ended_at IS NULL
                )
            ) OR (
                NEW.user_id IS NULL AND NEW.participant_id IS NOT NULL AND NEW.customer_session_id IS NOT NULL
            )
            SQL;

        $this->guard('INSERT', "NOT ({$identity})");
        $this->guard('UPDATE', 'NEW.notification_id <> OLD.notification_id'
            .' OR COALESCE(NEW.user_id, 0) <> COALESCE(OLD.user_id, 0)'
            .' OR COALESCE(NEW.participant_id, 0) <> COALESCE(OLD.participant_id, 0)'
            .' OR COALESCE(NEW.customer_session_id, 0) <> COALESCE(OLD.customer_session_id, 0)'
            ." OR (NEW.status <> OLD.status AND (OLD.status IN ('cancelled', 'expired', 'resolved')"
            ." OR (NEW.status IN ('accepted', 'failed') AND OLD.status <> 'processing')"
            ." OR NEW.status = 'pending'))");

        Schema::create('notification_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipient_id')->constrained('notification_recipients')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('channel', 24);
            $table->string('outcome', 24);
            $table->timestamp('created_at');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['recipient_id', 'sequence']);
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('hotel_id');
            $table->unsignedBigInteger('outlet_id');
            $table->boolean('sound')->default(true);
            $table->boolean('voice')->default(true);
            $table->string('language', 2)->nullable();
            $table->foreign(['hotel_id', 'outlet_id'])->references(['hotel_id', 'id'])->on('outlets')->restrictOnDelete();
            $table->unique(['hotel_id', 'outlet_id', 'user_id']);
        });

        Schema::create('notification_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_id')->nullable()->constrained('operational_notifications')->restrictOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('notification_recipients')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('hotel_id');
            $table->unsignedBigInteger('outlet_id');
            $table->string('event', 32);
            $table->timestamp('created_at');
            $table->foreign(['hotel_id', 'outlet_id'])->references(['hotel_id', 'id'])->on('outlets')->restrictOnDelete();
            $table->foreign(['hotel_id', 'outlet_id', 'notification_id'], 'notification_history_scope_reference')
                ->references(['hotel_id', 'outlet_id', 'id'])->on('operational_notifications')->restrictOnDelete();
            $table->index(['hotel_id', 'outlet_id', 'id']);
            $table->foreign(['notification_id', 'recipient_id'], 'notification_history_recipient_reference')
                ->references(['notification_id', 'id'])->on('notification_recipients')->restrictOnDelete();
            $table->index(['recipient_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['notification_histories', 'notification_preferences', 'notification_delivery_attempts', 'notification_recipients', 'operational_notifications', 'notification_outbox'] as $table) {
            Schema::dropIfExists($table);
        }

    }

    private function guard(string $event, string $invalid): void
    {
        $name = 'notification_recipient_'.strtolower($event);
        $message = 'Invalid notification recipient scope';
        $body = match (DB::getDriverName()) {
            'sqlite' => "WHEN {$invalid} BEGIN SELECT RAISE(ABORT, '{$message}'); END",
            'mysql', 'mariadb' => "FOR EACH ROW BEGIN IF {$invalid} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END",
            default => throw new RuntimeException('Unsupported database for notification recipient integrity.'),
        };

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON notification_recipients {$body}");
    }
};
