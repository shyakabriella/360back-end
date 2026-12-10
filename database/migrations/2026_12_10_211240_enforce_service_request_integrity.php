<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ACTIVE_SLOT = <<<'SQL'
        (
            NEW.status IN ('pending', 'acknowledged', 'in_progress')
            AND NEW.active_slot IS NOT NULL AND NEW.active_slot = 1
        ) OR (
            NEW.status IN ('completed', 'cancelled', 'rejected')
            AND NEW.active_slot IS NULL
        )
        SQL;

    private const HISTORY_PARTICIPANT = <<<'SQL'
        NEW.customer_session_participant_id IS NULL OR EXISTS (
            SELECT 1 FROM customer_session_participants participant
            JOIN customer_service_requests service_request
                ON service_request.customer_session_id = participant.customer_session_id
            WHERE service_request.id = NEW.customer_service_request_id
                AND participant.id = NEW.customer_session_participant_id
        )
        SQL;

    public function up(): void
    {
        foreach ([
            'customer_service_requests' => self::ACTIVE_SLOT,
            'customer_service_request_histories' => self::HISTORY_PARTICIPANT,
        ] as $table => $condition) {
            if (DB::table($table, 'record')->whereRaw('NOT ('.str_replace('NEW.', 'record.', $condition).')')->exists()) {
                throw new RuntimeException("Existing invalid service request records in {$table}.");
            }
        }

        $this->guard('customer_service_requests', 'INSERT', 'service_request_slot_insert', self::ACTIVE_SLOT);
        $this->guard('customer_service_requests', 'UPDATE', 'service_request_slot_update',
            '('.self::ACTIVE_SLOT.') AND NEW.customer_session_id = OLD.customer_session_id'
                .' AND NEW.customer_session_participant_id = OLD.customer_session_participant_id');
        foreach (['INSERT', 'UPDATE'] as $event) {
            $this->guard('customer_service_request_histories', $event, 'service_history_scope_'.strtolower($event), self::HISTORY_PARTICIPANT);
        }
        $this->guard('customer_session_participants', 'UPDATE', 'service_history_participant_update',
            'NEW.customer_session_id = OLD.customer_session_id');
    }

    public function down(): void
    {
        foreach ([
            'service_history_participant_update',
            'service_history_scope_update',
            'service_history_scope_insert',
            'service_request_slot_update',
            'service_request_slot_insert',
        ] as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }
    }

    private function guard(string $table, string $event, string $name, string $condition): void
    {
        $message = 'Invalid customer service request integrity';

        $body = match (DB::getDriverName()) {
            'sqlite' => "WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, '{$message}'); END",
            'mysql', 'mariadb' => "FOR EACH ROW BEGIN IF NOT ({$condition}) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END",
            default => throw new RuntimeException('Unsupported driver for service request integrity constraints.'),
        };

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} {$body}");
    }
};
