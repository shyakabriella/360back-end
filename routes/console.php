<?php

use App\Modules\ApartmentReservation\Services\ReservationService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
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

Artisan::command('reservations:expire', function (): void {
    $hotel = app(ApartmentUnitService::class)->property();
    app(ReservationService::class)->expire($hotel);
})->purpose('Release expired temporary reservation holds');
Schedule::command('reservations:expire')->everyMinute()->timezone('Africa/Kigali')->withoutOverlapping(5);
