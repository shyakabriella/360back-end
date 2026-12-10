<?php

namespace App\Modules\Menu\Services;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MenuLifecycleAudit
{
    public static function record(string $action, Menu $menu, Model $record, ?User $actor): void
    {
        $context = [
            'hotel_id' => $menu->hotel_id,
            'outlet_id' => $menu->outlet_id,
            'menu_public_id' => $menu->public_id,
            'record_type' => class_basename($record),
            'record_public_id' => $record->public_id,
            'actor_id' => $actor?->getKey(),
            'occurred_at' => now()->toISOString(),
        ];

        DB::afterCommit(fn () => Log::notice('menus.'.$action, $context));
    }
}
