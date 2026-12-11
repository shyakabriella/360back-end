<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('service_requests.schedule_enabled')) {
    Schedule::command('irp:service-requests-escalate --reconcile')->everyMinute()->withoutOverlapping();
}

if (config('bar.delay_schedule_enabled')) {
    Schedule::command('irp:bar-escalate-delays --scheduled')->everyMinute()->withoutOverlapping();
}
