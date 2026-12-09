<?php

use App\Http\Controllers\AlbumPhotosController;
use App\Http\Controllers\BandsController;
use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\ColourChartController;
use App\Http\Controllers\DateCardSheetController;
use App\Http\Controllers\DateCardYearController;
use App\Http\Controllers\DesignImagesController;
use App\Http\Controllers\FaceDetectionController;
use App\Http\Controllers\FaceDetectionFilesController;
use App\Http\Controllers\FramesController;
use App\Http\Controllers\HiddenPhotosController;
use App\Http\Controllers\IconSheetController;
use App\Http\Controllers\InkOptionsController;
use App\Http\Controllers\PreviewBandsController;
use App\Http\Controllers\PreviewCatalogueController;
use App\Http\Controllers\PreviewColourChartController;
use App\Http\Controllers\PreviewDateCardsController;
use App\Http\Controllers\PreviewDeviceRequestsController;
use App\Http\Controllers\PreviewFacesController;
use App\Http\Controllers\PreviewFramesController;
use App\Http\Controllers\PreviewIconsController;
use App\Http\Controllers\PreviewPhotosController;
use App\Http\Controllers\PreviewsController;
use App\Http\Controllers\PreviewTimeTravelController;
use App\Http\Controllers\PreviewTimeTravelFramesController;
use App\Http\Controllers\PreviewYearController;
use App\Http\Controllers\RenderedFilesController;
use App\Http\Controllers\RendersController;
use App\Http\Controllers\ScenarioPhotosController;
use App\Http\Controllers\SnapshotFramesController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/preview');

Route::get('/frames/{scenario}', [FramesController::class, 'show'])->name('frames.show');

Route::get('/snapshots/{path}', [SnapshotFramesController::class, 'show'])
    ->where('path', '[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*')
    ->name('snapshots.show');

Route::get('/catalogue', [CatalogueController::class, 'index'])->name('catalogue');

Route::get('/colour-chart', [ColourChartController::class, 'show'])->name('colourChart');

Route::get('/icon-sheet', [IconSheetController::class, 'show'])->name('iconSheet');

Route::get('/date-card-sheet', [DateCardSheetController::class, 'show'])->name('dateCardSheet');

Route::get('/date-card-year', [DateCardYearController::class, 'show'])->name('dateCardYear');

Route::get('/bands', [BandsController::class, 'index'])->name('bands');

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
    Route::get('/frames/{scenario}', [PreviewFramesController::class, 'show'])->name('frames.show');
    Route::get('/catalogue', [PreviewCatalogueController::class, 'show'])->name('catalogue.show');
    Route::get('/colour-chart', [PreviewColourChartController::class, 'show'])->name('colourChart.show');
    Route::get('/options', [InkOptionsController::class, 'index'])->name('options.index');
    Route::get('/faces', [PreviewFacesController::class, 'index'])->name('faces.index');
    Route::get('/photos', [PreviewPhotosController::class, 'index'])->name('photos.index');
    Route::post('/hidden-photos', [HiddenPhotosController::class, 'store'])->name('hiddenPhotos.store');
    Route::delete('/hidden-photos', [HiddenPhotosController::class, 'destroy'])->name('hiddenPhotos.destroy');
    Route::get('/icons', [PreviewIconsController::class, 'index'])->name('icons.index');
    Route::get('/date-cards', [PreviewDateCardsController::class, 'index'])->name('dateCards.index');
    Route::get('/device-log', [PreviewDeviceRequestsController::class, 'index'])->name('deviceRequests.index');
    Route::get('/time-travel', [PreviewTimeTravelController::class, 'show'])->name('timeTravel.show');
    Route::get('/time-travel/frame', [PreviewTimeTravelFramesController::class, 'show'])->name('timeTravelFrames.show');
    Route::get('/year', [PreviewYearController::class, 'show'])->name('year.show');
    Route::get('/bands', [PreviewBandsController::class, 'index'])->name('bands.index');
    Route::post('/renders', [RendersController::class, 'store'])->name('renders.store');
    Route::get('/files/{path}', [RenderedFilesController::class, 'show'])->where('path', '.*')->name('files.show');
    Route::get('/design/{name}', [DesignImagesController::class, 'show'])->name('design.show');
});
