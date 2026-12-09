<?php

use App\Http\Controllers\AlbumPhotosController;
use App\Http\Controllers\FaceDetectionController;
use App\Http\Controllers\FaceDetectionFilesController;
use App\Http\Controllers\FramesController;
use App\Http\Controllers\HiddenPhotosController;
use App\Http\Controllers\PreviewDeviceRequestsController;
use App\Http\Controllers\PreviewPhotosController;
use App\Http\Controllers\PreviewsController;
use App\Http\Controllers\PreviewTimeTravelController;
use App\Http\Controllers\PreviewTimeTravelFramesController;
use App\Http\Controllers\RenderedFilesController;
use App\Http\Controllers\ScenarioPhotosController;
use App\Http\Controllers\SnapshotFramesController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/preview');

Route::get('/frames/{scenario}', [FramesController::class, 'show'])->name('frames.show');

Route::get('/snapshots/{path}', [SnapshotFramesController::class, 'show'])
    ->where('path', '[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*')
    ->name('snapshots.show');

Route::get('/scenario-photos/{path}', [ScenarioPhotosController::class, 'show'])
    ->where('path', '.*')
    ->name('scenarioPhotos.show');

Route::get('/album-photos/{path}', [AlbumPhotosController::class, 'show'])
    ->where('path', '.*')
    ->name('albumPhotos.show');

Route::get('/face-detection', [FaceDetectionController::class, 'show'])->name('faceDetection.show');

Route::get('/face-detection/files/{file}', [FaceDetectionFilesController::class, 'show'])
    ->where('file', '.*')
    ->name('faceDetectionFiles.show');

Route::prefix('preview')->name('preview.')->group(function () {
    Route::get('/', [PreviewsController::class, 'index'])->name('index');
    Route::get('/photos', [PreviewPhotosController::class, 'index'])->name('photos.index');
    Route::post('/hidden-photos', [HiddenPhotosController::class, 'store'])->name('hiddenPhotos.store');
    Route::delete('/hidden-photos', [HiddenPhotosController::class, 'destroy'])->name('hiddenPhotos.destroy');
    Route::get('/device-log', [PreviewDeviceRequestsController::class, 'index'])->name('deviceRequests.index');
    Route::get('/time-travel', [PreviewTimeTravelController::class, 'show'])->name('timeTravel.show');
    Route::get('/time-travel/frame', [PreviewTimeTravelFramesController::class, 'show'])->name('timeTravelFrames.show');
    Route::get('/files/{path}', [RenderedFilesController::class, 'show'])->where('path', '.*')->name('files.show');
});
