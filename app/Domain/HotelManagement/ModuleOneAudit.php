<?php

namespace App\Domain\HotelManagement;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ModuleOneAudit
{
    public static function record(?User $actor, string $action, ?string $subject = null, array $details = []): void
    {
        DB::table('module_one_audits')->insert([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject' => $subject,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
