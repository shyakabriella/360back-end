<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\CustomerSession\Middleware\AuthenticateCustomerSession;
use App\Modules\Notification\Controllers\NotificationChannelController;
use App\Modules\Notification\Controllers\NotificationInboxController;
use App\Modules\Notification\Controllers\NotificationPreferenceController;
use App\Modules\Notification\Controllers\NotificationReportController;
use Illuminate\Support\Facades\Route;

$inbox = static function (bool $employee): void {
    Route::get('/', [NotificationInboxController::class, 'index']);
    Route::get('counts', [NotificationInboxController::class, 'counts']);
    Route::get('channel', [NotificationChannelController::class, 'show']);
    Route::post('channel/auth', [NotificationChannelController::class, 'authorize']);
    Route::get('{publicId}/history', [NotificationInboxController::class, 'history'])->whereUlid('publicId');
    Route::get('{publicId}', [NotificationInboxController::class, 'show'])->whereUlid('publicId');
    Route::post('{publicId}/{action}', [NotificationInboxController::class, 'action'])
        ->whereUlid('publicId')->whereIn('action', $employee ? ['read', 'unread', 'acknowledge'] : ['read', 'acknowledge']);
};

Route::prefix('v1/customer/notifications')
    ->middleware(['throttle:90,1,customer-notifications', AuthenticateCustomerSession::class])
    ->group(fn () => $inbox(false));

Route::prefix('v1/hotels/{hotel}/outlets/{outlet}/notifications')
    ->whereUlid(['hotel', 'outlet'])
    ->middleware([
        'auth:sanctum', EnsureBearerToken::class, EnsureAccountIsActive::class,
        EnsurePasswordChanged::class, 'throttle:120,1,staff-notifications',
    ])->group(function () use ($inbox): void {
        $inbox(true);
        Route::post('bulk-read', [NotificationInboxController::class, 'bulkRead']);
        Route::get('preferences', [NotificationPreferenceController::class, 'show']);
        Route::patch('preferences', [NotificationPreferenceController::class, 'update']);
        Route::get('reports/summary', [NotificationReportController::class, 'summary']);
        Route::get('reports/failures', [NotificationReportController::class, 'failures']);
        Route::get('reports/history', [NotificationReportController::class, 'history']);
        Route::post('reports/{publicId}/retry', [NotificationReportController::class, 'retry'])->whereUlid('publicId');
    });
