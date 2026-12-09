<?php

use App\Frame\Actions\DitherPhotoAction;
use App\Frame\Actions\DitherPhotoWithCacheAction;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    fakeFramesDisk();

    $this->photo = sys_get_temp_dir().'/familieframe-test-photo-'.uniqid().'.jpg';
    $this->crop = ['x' => 0, 'y' => 100, 'width' => 2400, 'height' => 1380];

    File::copy(resource_path('scenarios/photos/people/portrait-woman-close-smiling.jpg'), $this->photo);

    $this->ditherPhoto = Mockery::mock(DitherPhotoAction::class)->makePartial();

    $this->app->instance(DitherPhotoAction::class, $this->ditherPhoto);
});

afterEach(function () {
    File::delete($this->photo);
});

it('dithers a photo once and returns the same pixels from the cache after that, touching the file', function () {
    $this->ditherPhoto->shouldReceive('execute')->once()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $first = $action->execute($this->photo, 120, 69, $this->crop);

    $cached = Storage::disk('frames')->path(Storage::disk('frames')->files('photo-cache')[0]);
    touch($cached, strtotime('2026-01-01'));
    clearstatcache();

    $second = $action->execute($this->photo, 120, 69, $this->crop);
    clearstatcache();

    expect($second->pixels)->toBe($first->pixels)
        ->and(filemtime($cached))->toBeGreaterThan(strtotime('2026-11-01'));
});

it('dithers again when an input changes', function (Closure $change) {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $action->execute($this->photo, 120, 69, $this->crop);

    [$width, $crop] = $change($this->photo, $this->crop);

    $action->execute($this->photo, $width, 69, $crop);
})->with([
    'size' => fn (string $photo, array $crop) => [121, $crop],
    'crop' => fn (string $photo, array $crop) => [120, [...$crop, 'y' => 0]],
    'photo' => fn (string $photo, array $crop) => [120, $crop, File::copy(resource_path('scenarios/photos/foto-07.jpg'), $photo)],
    'dither setting' => fn (string $photo, array $crop) => [120, $crop, config()->set('inks.dither.contrast', 1.3)],
    'palette' => fn (string $photo, array $crop) => [120, $crop, config()->set('inks.palette.red', '#B02030')],
    'version' => fn (string $photo, array $crop) => [120, $crop, config()->set('frame.version', 'abc123')],
]);

it('dithers again when a cached file is cut short', function () {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $action->execute($this->photo, 120, 69, $this->crop);

    Storage::disk('frames')->put(Storage::disk('frames')->files('photo-cache')[0], 'short');

    expect(strlen($action->execute($this->photo, 120, 69, $this->crop)->pixels))->toBe(120 * 69);
});
