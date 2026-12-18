<?php

use App\Http\Controllers\Tesserae\DiscoveriesController;
use App\Http\Controllers\Tesserae\FramesController;
use App\Http\Controllers\Tesserae\RendersController;
use App\Http\Controllers\Tesserae\StatusesController;
use App\Http\Middleware\AuthenticateTesseraeDevice;
use Illuminate\Support\Facades\Route;

/*
 * The device API of the Tesserae firmware (docs/TESSERAE.md). Their protocol fixes these
 * paths; only the download path is ours.
 */
Route::prefix('v1/device')->name('tesserae.')->group(function () {
    Route::post('/discover', [DiscoveriesController::class, 'store'])->name('discoveries.store');
    Route::post('/register', [DiscoveriesController::class, 'store'])->name('registrations.store');

    Route::get('/{deviceId}/renders/{renderId}.bin', [RendersController::class, 'show'])
        ->where('renderId', '[0-9a-f]{16}')
        ->name('renders.show');

    Route::middleware(AuthenticateTesseraeDevice::class)->group(function () {
        Route::get('/{deviceId}/frame', [FramesController::class, 'show'])->name('frames.show');
        Route::post('/{deviceId}/status', [StatusesController::class, 'store'])->name('statuses.store');
    });
});
