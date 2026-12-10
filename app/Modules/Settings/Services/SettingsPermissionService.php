<?php

namespace App\Modules\Settings\Services;

use InvalidArgumentException;

class SettingsPermissionService
{
    public function __construct(
        private SettingsRegistry $registry
    ) {}

    public function permission(
        string $category,
        string $action
    ): string {
        $this->registry->category($category);

        if (! in_array($action, ['view', 'update'], true)) {
            throw new InvalidArgumentException(
                'Unsupported settings action.'
            );
        }

        return 'settings.'.$category.'.'.$action;
    }

    public function all(): array
    {
        return config('settings_permissions', []);
    }
}
