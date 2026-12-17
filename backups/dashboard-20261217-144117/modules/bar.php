<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Bar\Controllers\BarDisplayController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/outlets/{outlet}/bar')
    ->whereUlid(['hotel', 'outlet', 'profile', 'assignment', 'ticket', 'item'])
    ->middleware(['auth:sanctum', EnsureBearerToken::class, EnsureAccountIsActive::class, EnsurePasswordChanged::class])
    ->name('bar.')
    ->group(function (): void {
        Route::get('profiles', [BarDisplayController::class, 'profiles'])->name('profiles.index');
        Route::post('profiles', [BarDisplayController::class, 'createProfile'])->name('profiles.create');

        Route::prefix('profiles/{profile}')->group(function (): void {
            Route::get('/', [BarDisplayController::class, 'profile'])->name('profiles.show');
            Route::patch('/', [BarDisplayController::class, 'configureProfile'])->name('profiles.update');
            foreach (['activate', 'deactivate', 'operations'] as $operation) {
                Route::post($operation, [BarDisplayController::class, 'profileOperation'])->defaults('operation', $operation)->name('profiles.'.$operation);
            }

            Route::get('staff', [BarDisplayController::class, 'staff'])->name('staff.index');
            Route::post('staff', [BarDisplayController::class, 'assignStaff'])->name('staff.assign');
            foreach (['release', 'handover'] as $operation) {
                Route::post('staff/{assignment}/'.$operation, [BarDisplayController::class, 'staffOperation'])
                    ->defaults('operation', $operation)->name('staff.'.$operation);
            }

            Route::get('tickets', [BarDisplayController::class, 'tickets'])->name('tickets.index');
            foreach (['incoming', 'mine', 'unassigned', 'delayed', 'awaiting-collection'] as $queue) {
                Route::get('queues/'.$queue, [BarDisplayController::class, 'tickets'])->defaults('queue', $queue)->name('queues.'.$queue);
            }

            Route::get('tickets/{ticket}', [BarDisplayController::class, 'ticket'])->name('tickets.show');
            Route::get('tickets/{ticket}/history', [BarDisplayController::class, 'history'])->name('tickets.history');
            foreach (['accept', 'start', 'estimate', 'priority', 'assign', 'transfer', 'balance', 'reject', 'cancel'] as $operation) {
                Route::post('tickets/{ticket}/'.$operation, [BarDisplayController::class, 'ticketOperation'])
                    ->defaults('operation', $operation)->name('tickets.'.$operation);
            }

            Route::get('tickets/{ticket}/items/{item}/collection', [BarDisplayController::class, 'collectionItem'])->name('items.collection');
            foreach (['start', 'fulfill-stock', 'ready', 'collect', 'waste'] as $operation) {
                Route::post('tickets/{ticket}/items/{item}/'.$operation, [BarDisplayController::class, 'itemOperation'])
                    ->defaults('operation', $operation)->name('items.'.$operation);
            }

            Route::get('workload', [BarDisplayController::class, 'workload'])->name('workload');
            Route::get('performance', [BarDisplayController::class, 'performance'])->name('performance');
        });
    });
