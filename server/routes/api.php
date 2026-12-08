<?php

use App\Http\Controllers\DeviceFramesController;
use App\Http\Controllers\Tesserae\CapabilitiesController;
use App\Http\Controllers\Tesserae\DiscoveriesController;
use App\Http\Controllers\Tesserae\FramesController;
use App\Http\Controllers\Tesserae\LogsController;
use App\Http\Controllers\Tesserae\RegistrationsController;
use App\Http\Controllers\Tesserae\RendersController;
use App\Http\Controllers\Tesserae\StatusesController;
use App\Http\Middleware\AuthenticateTesseraeDevice;
use Illuminate\Support\Facades\Route;

Route::get('/frame', [DeviceFramesController::class, 'show'])->name('deviceFrames.show');

/*
 * The device API of the Tesserae firmware (docs/TESSERAE.md). Their protocol fixes these
 * paths; only the download path is ours. The firmware sets its clock from the `Date` header,
 * which every Laravel response carries.
 */
Route::name('tesserae.')->group(function () {
    Route::get('/app/v1', [CapabilitiesController::class, 'show'])->name('capabilities.show');

    Route::prefix('v1/device')->group(function () {
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/discover', [DiscoveriesController::class, 'store'])->name('discoveries.store');
            Route::post('/register', [RegistrationsController::class, 'store'])->name('registrations.store');
        });

        Route::get('/{deviceId}/renders/{renderId}.bin', [RendersController::class, 'show'])
            ->where('renderId', '[0-9a-f]{16}')
            ->name('renders.show');

        Route::middleware(AuthenticateTesseraeDevice::class)->group(function () {
            Route::get('/{deviceId}/frame', [FramesController::class, 'show'])->name('frames.show');
            Route::post('/{deviceId}/status', [StatusesController::class, 'store'])->name('statuses.store');
            Route::post('/{deviceId}/log', [LogsController::class, 'store'])->name('logs.store');
        });
    });
});
