<?php

namespace App\Modules\Settings\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\Hotel;
use App\Models\HotelSetting;
use App\Models\User;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use Illuminate\Support\Arr;

class DatabaseHotelSettingsRepository implements HotelSettingsRepository
{
    private const array GENERAL = ['currency', 'timezone', 'language'];

    private const array RATES = ['tax_percentage' => 'tax_rate', 'service_charge_percentage' => 'service_charge_rate'];

    public function getOverrides(Hotel $hotel): array
    {
        $record = $hotel->settings()->first();
        if ($record === null) {
            return [];
        }

        $configuration = $record->configuration ?? [];
        $configuration['general'] = array_replace($configuration['general'] ?? [], $record->only(self::GENERAL));
        $configuration['billing'] = array_replace($configuration['billing'] ?? [], [
            'tax_percentage' => (float) $record->tax_rate,
            'service_charge_percentage' => (float) $record->service_charge_rate,
        ]);

        if (array_key_exists('prices_include_tax', $record->operations ?? [])) {
            $configuration['billing']['prices_include_tax'] = (bool) $record->operations['prices_include_tax'];
        }

        return $configuration;
    }

    public function updateCategory(Hotel $hotel, string $category, array $settings, User $actor): array
    {
        $record = $hotel->settings()->firstOrCreate()->refresh();
        $before = $this->getOverrides($hotel)[$category] ?? [];
        $configuration = $record->configuration ?? [];
        $configuration[$category] = array_replace($configuration[$category] ?? [], $this->applyShared($record, $category, $settings));
        $record->configuration = $configuration;
        $record->save();
        ModuleOneAudit::record($actor, 'hotel.configuration.updated', $hotel->public_id, [
            'category' => $category, 'keys' => array_keys($settings),
        ]);

        return array_replace($before, $settings);
    }

    public function resetCategory(Hotel $hotel, string $category, User $actor): void
    {
        $record = $hotel->settings()->firstOrCreate()->refresh();
        $configuration = $record->configuration ?? [];
        unset($configuration[$category]);
        $this->applyShared($record, $category, config('hotel_defaults')[$category]);
        $record->configuration = $configuration;
        $record->save();
        ModuleOneAudit::record($actor, 'hotel.configuration.reset', $hotel->public_id, ['category' => $category]);
    }

    private function applyShared(HotelSetting $record, string $category, array $settings): array
    {
        if ($category === 'general') {
            $record->fill(Arr::only($settings, self::GENERAL));

            return Arr::except($settings, self::GENERAL);
        }
        if ($category === 'billing') {
            foreach (self::RATES as $key => $column) {
                if (array_key_exists($key, $settings)) {
                    $record->{$column} = $settings[$key];
                }
            }
            if (array_key_exists('prices_include_tax', $settings)) {
                $record->operations = array_replace($record->operations ?? [], [
                    'prices_include_tax' => $settings['prices_include_tax'],
                ]);
            }

            return Arr::except($settings, [...array_keys(self::RATES), 'prices_include_tax']);
        }

        return $settings;
    }
}
