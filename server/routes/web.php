<?php

use App\Http\Controllers\CatalogueController;
use App\Http\Controllers\ColourChartController;
use App\Http\Controllers\DesignImagesController;
use App\Http\Controllers\FramesController;
use App\Http\Controllers\InkOptionsController;
use App\Http\Controllers\PreviewCatalogueController;
use App\Http\Controllers\PreviewColourChartController;
use App\Http\Controllers\PreviewFacesController;
use App\Http\Controllers\PreviewFramesController;
use App\Http\Controllers\PreviewsController;
use App\Http\Controllers\RenderedFilesController;
use App\Http\Controllers\RendersController;
use App\Http\Controllers\ScenarioPhotosController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/preview');

Route::get('/frames/{scenario}', [FramesController::class, 'show'])->name('frames.show');

Route::get('/catalogue', [CatalogueController::class, 'index'])->name('catalogue');

Route::get('/colour-chart', [ColourChartController::class, 'show'])->name('colourChart');

Route::get('/scenario-photos/{path}', [ScenarioPhotosController::class, 'show'])
    ->where('path', '.*')
    ->name('scenarioPhotos.show');

Route::prefix('preview')->name('preview.')->group(function () {
    Route::get('/', [PreviewsController::class, 'index'])->name('index');
    Route::get('/frames/{scenario}', [PreviewFramesController::class, 'show'])->name('frames.show');
    Route::get('/catalogue', [PreviewCatalogueController::class, 'show'])->name('catalogue.show');
    Route::get('/colour-chart', [PreviewColourChartController::class, 'show'])->name('colourChart.show');
    Route::get('/options', [InkOptionsController::class, 'index'])->name('options.index');
    Route::get('/faces', [PreviewFacesController::class, 'index'])->name('faces.index');
    Route::post('/renders', [RendersController::class, 'store'])->name('renders.store');
    Route::get('/files/{path}', [RenderedFilesController::class, 'show'])->where('path', '.*')->name('files.show');
    Route::get('/design/{name}', [DesignImagesController::class, 'show'])->name('design.show');
});
