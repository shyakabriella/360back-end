<?php

namespace Database\Seeders;

final class NotificationPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        $this->register(config('notification_permissions', []));
    }
}
