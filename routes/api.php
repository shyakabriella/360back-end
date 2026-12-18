<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

require __DIR__.'/modules/authentication.php';
require __DIR__.'/modules/departments.php';
require __DIR__.'/modules/settings.php';
require __DIR__.'/modules/outlets.php';
require __DIR__.'/modules/tables.php';
require __DIR__.'/modules/table-workspace.php';
require __DIR__.'/modules/service-requests.php';
require __DIR__.'/modules/notifications.php';

require __DIR__.'/modules/qr-codes.php';
require __DIR__.'/modules/qr-workspace.php';
require __DIR__.'/modules/customer-sessions.php';
require __DIR__.'/modules/session-workspace.php';

require __DIR__.'/modules/menu-content.php';
require __DIR__.'/modules/menus.php';
require __DIR__.'/modules/menu-workspace.php';

require __DIR__.'/modules/service-request-workspace.php';

require __DIR__.'/modules/business.php';

require __DIR__.'/modules/dashboard.php';
require __DIR__.'/modules/apartment-categories.php';

require __DIR__.'/modules/apartment-units.php';

require __DIR__.'/modules/apartment-availability.php';
require __DIR__.'/modules/apartment-pricing.php';
require __DIR__.'/modules/apartment-amenities.php';
require __DIR__.'/modules/apartment-maintenance.php';
require __DIR__.'/modules/apartment-reservations.php';
require __DIR__.'/modules/apartment-front-desk.php';
