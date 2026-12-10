<?php

namespace App\Modules\Settings\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SettingsRegistry
{
    public function defaults(): array
    {
        return config('hotel_defaults', []);
    }

    public function categories(): array
    {
        return array_keys($this->defaults());
    }

    public function category(string $category): array
    {
        $defaults = $this->defaults();

        if (! array_key_exists($category, $defaults)) {
            throw ValidationException::withMessages([
                'category' => 'Unknown settings category.',
            ]);
        }

        return $defaults[$category];
    }

    public function validate(
        string $category,
        array $settings
    ): array {
        $defaults = $this->category($category);

        $rules = [];

        foreach ($settings as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                throw ValidationException::withMessages([
                    $key => 'Unknown hotel setting.',
                ]);
            }

            $rule = config('hotel_setting_rules', [])[
                $category.'.'.$key
            ] ?? null;

            if (! $rule) {
                throw new \LogicException(
                    'Missing validation rule for '.$category.'.'.$key
                );
            }

            $rules[$key] = $rule;
        }

        $validated = Validator::make(
            $settings,
            $rules
        )->validate();

        foreach ($validated as $key => $value) {
            if (is_bool($defaults[$key])) {
                $validated[$key] = filter_var(
                    $value,
                    FILTER_VALIDATE_BOOLEAN
                );
            } elseif ($value !== null && is_numeric($value)) {
                $rule = $rules[$key];

                if (str_contains($rule, '|integer')) {
                    $validated[$key] = (int) $value;
                } elseif (str_contains($rule, '|numeric')) {
                    $validated[$key] = $value + 0;
                }
            }
        }

        return $validated;
    }

    public function resolve(array $overrides = []): array
    {
        $resolved = $this->defaults();

        foreach ($overrides as $category => $settings) {
            if (! is_array($settings)) {
                throw ValidationException::withMessages([
                    $category => 'Invalid settings category.',
                ]);
            }

            $validated = $this->validate(
                $category,
                $settings
            );

            $resolved[$category] = array_replace(
                $resolved[$category],
                $validated
            );
        }

        return $resolved;
    }

    public function get(
        string $key,
        array $overrides = []
    ): mixed {
        $resolved = $this->resolve($overrides);

        if (! Arr::has($resolved, $key)) {
            throw ValidationException::withMessages([
                'key' => 'Unknown hotel setting.',
            ]);
        }

        return Arr::get($resolved, $key);
    }

    public function count(): int
    {
        return count(Arr::dot($this->defaults()));
    }
}
