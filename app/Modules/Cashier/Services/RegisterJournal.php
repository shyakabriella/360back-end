<?php

namespace App\Modules\Cashier\Services;

use App\Modules\Cashier\Events\CashierActivity;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class RegisterJournal
{
    public function lock(int $registerId, Closure $operation): mixed
    {
        return DB::transaction(function () use ($registerId, $operation): mixed {
            // An initial write also takes SQLite's writer lock before any balance reads.
            DB::table('cash_registers')->where('id', $registerId)->update(['id' => $registerId]);
            $register = DB::table('cash_registers')->where('id', $registerId)->lockForUpdate()->first();
            abort_unless($register, 404);

            return $operation($register);
        }, 3);
    }

    public function record(stdClass $register, int $actor, string $action, string $subject, array $details = []): void
    {
        $id = (string) Str::ulid();
        $at = now()->utc()->format('Y-m-d H:i:s');
        DB::table('cashier_register_history')->insert([
            'public_id' => $id, 'register_id' => $register->id, 'actor_id' => $actor,
            'action' => $action, 'subject' => $subject, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'recorded_at' => $at,
        ]);

        event(new CashierActivity($id, $action, $register->hotel_id, $register->outlet_id, $register->public_id, $subject, $at));
    }
}
