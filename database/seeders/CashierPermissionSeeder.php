<?php

namespace Database\Seeders;

final class CashierPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        $this->register(config('cashier.permissions', []));
    }
}
