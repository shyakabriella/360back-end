<?php

namespace App\Modules\Notification\Services;

use App\Models\Hotel;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\Settings\Services\SettingsRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

final class NotificationSettings
{
    public function __construct(private SettingsRegistry $registry, private Container $container) {}

    public function effective(Hotel $hotel): array
    {
        $overrides = $this->container->bound(HotelSettingsRepository::class)
            ? $this->container->make(HotelSettingsRepository::class)->getOverrides($hotel)
            : [];

        return $this->registry->resolve($overrides);
    }

    public function flag(Hotel $hotel, string $key): bool
    {
        return data_get($this->effective($hotel), $key) === true;
    }

    public function preference(int $hotel, int $outlet, int $user): array
    {
        $row = DB::table('notification_preferences')->where([
            'hotel_id' => $hotel, 'outlet_id' => $outlet, 'user_id' => $user,
        ])->first();

        return ['sound' => $row === null || (bool) $row->sound, 'voice' => $row === null || (bool) $row->voice, 'language' => $row?->language];
    }

    public function alerts(object $row, array $settings, array $preferences): array
    {
        $flags = $settings['notifications'];

        return [
            'sound' => $flags['enabled'] && $flags['sound_alerts_enabled'] && $preferences['sound'],
            'voice' => $flags['enabled'] && $flags['voice_alerts_enabled'] && $preferences['voice'],
            'voice_volume' => $flags['voice_volume'],
            'language' => $preferences['language'] ?? $settings['general']['language'],
            'message_key' => 'notifications.'.$row->type,
            'repeat_seconds' => $row->actionable ? $flags['repeat_alert_seconds'] : null,
        ];
    }
}
