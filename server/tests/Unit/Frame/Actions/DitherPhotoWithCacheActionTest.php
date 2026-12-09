<?php

use App\Frame\Actions\DitherPhotoAction;
use App\Frame\Actions\DitherPhotoWithCacheAction;
use App\Photos\Faces\Face;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    fakeFramesDisk();

    $this->photo = sys_get_temp_dir().'/familieframe-test-photo-'.uniqid().'.jpg';

    File::copy(resource_path('scenarios/photos/people/portrait-woman-close-smiling.jpg'), $this->photo);

    $this->ditherPhoto = Mockery::mock(DitherPhotoAction::class)->makePartial();

    $this->app->instance(DitherPhotoAction::class, $this->ditherPhoto);
});

afterEach(function () {
    File::delete($this->photo);
});

it('dithers a photo once and returns the same pixels from the cache after that', function () {
    $this->ditherPhoto->shouldReceive('execute')->once()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $first = $action->execute($this->photo, 120, 69);
    $second = $action->execute($this->photo, 120, 69);

    expect($second->pixels)->toBe($first->pixels)
        ->and($second->pixels)->toBe((new DitherPhotoAction)->execute($this->photo, 120, 69)->pixels)
        ->and([$second->width, $second->height])->toBe([120, 69]);
});

it('misses the cache for another size', function () {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $action->execute($this->photo, 120, 69);
    $action->execute($this->photo, 120, 70);
});

it('misses the cache when an ink or dither setting changes', function (string $key, mixed $value) {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $before = $action->key($this->photo, 120, 69);
    $action->execute($this->photo, 120, 69);

    config()->set($key, $value);

    expect($action->key($this->photo, 120, 69))->not->toBe($before);

    $action->execute($this->photo, 120, 69);
})->with([
    'contrast' => ['inks.dither.contrast', 1.3],
    'saturation' => ['inks.dither.saturation', 1.0],
    'chroma weight' => ['inks.dither.chroma_weight', 1.0],
    'palette' => ['inks.palette.red', '#B02030'],
]);

it('misses the cache for another crop', function () {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $crop = ['x' => 0, 'y' => 100, 'width' => 2400, 'height' => 1380];

    $action->execute($this->photo, 120, 69);
    $action->execute($this->photo, 120, 69, $crop);
    $action->execute($this->photo, 120, 69, $crop);

    expect($action->key($this->photo, 120, 69, $crop))->not->toBe($action->key($this->photo, 120, 69));
});

it('misses the cache for another photo tuning or other faces', function () {
    $action = app(DitherPhotoWithCacheAction::class);
    $face = new Face(0.4, 0.3, 0.1, 0.1, 0.9);

    $keys = [
        $action->key($this->photo, 120, 69),
        $action->key($this->photo, 120, 69, tuning: 'careful'),
        $action->key($this->photo, 120, 69, tuning: 'stronger'),
        $action->key($this->photo, 120, 69, faces: [$face]),
    ];

    expect(array_unique($keys))->toHaveCount(4)
        ->and($action->key($this->photo, 120, 69, tuning: 'current'))->toBe($keys[0]);
});

it('passes the faces and the tuning to the dithering', function () {
    $face = new Face(0.4, 0.3, 0.1, 0.1, 0.9);

    $this->ditherPhoto->shouldReceive('execute')->once()->with($this->photo, 120, 69, null, [$face], 'careful')->passthru();

    app(DitherPhotoWithCacheAction::class)->execute($this->photo, 120, 69, null, [$face], 'careful');
});

it('misses the cache when the photo changes', function () {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $first = $action->execute($this->photo, 120, 69);

    File::copy(resource_path('scenarios/photos/foto-07.jpg'), $this->photo);

    $second = $action->execute($this->photo, 120, 69);

    expect($second->pixels)->not->toBe($first->pixels);
});

it('dithers again when a cached file is cut short', function () {
    $this->ditherPhoto->shouldReceive('execute')->twice()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $action->execute($this->photo, 120, 69);

    File::put(Storage::disk('frames')->path("photo-cache/{$action->key($this->photo, 120, 69)}.bin"), 'short');

    expect(strlen($action->execute($this->photo, 120, 69)->pixels))->toBe(120 * 69);
});

it('marks a cached photo as used on every hit, so the cleanup keeps it', function () {
    $this->ditherPhoto->shouldReceive('execute')->once()->passthru();

    $action = app(DitherPhotoWithCacheAction::class);

    $action->execute($this->photo, 120, 69);

    $path = Storage::disk('frames')->path("photo-cache/{$action->key($this->photo, 120, 69)}.bin");

    touch($path, strtotime('2026-01-01'));
    clearstatcache();

    $action->execute($this->photo, 120, 69);
    clearstatcache();

    expect(filemtime($path))->toBeGreaterThan(strtotime('2026-11-01'));
});
