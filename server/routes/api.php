<?php

use App\Http\Controllers\DeviceFramesController;
use Illuminate\Support\Facades\Route;

Route::get('/frame', [DeviceFramesController::class, 'show'])->name('deviceFrames.show');
