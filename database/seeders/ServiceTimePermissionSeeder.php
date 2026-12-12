<?php

namespace Database\Seeders;

final class ServiceTimePermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        $this->register(config('service_time.permissions', []));
    }
}
