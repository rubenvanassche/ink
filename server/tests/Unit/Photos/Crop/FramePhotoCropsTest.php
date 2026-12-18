<?php

use App\Models\Photo;
use App\Photos\Crop\FramePhotoCrops;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    [$photo] = storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 1, width: 1600, height: 2400, picture: 'people/portrait-woman-full-length-field.jpg');

    $this->photo = $photo->framePhoto()->name;
});

it('crops an album photo that was not searched yet like one without faces', function () {
    expect(app(FramePhotoCrops::class)->forPhoto($this->photo)->rectangle())->toBe(['x' => 0, 'y' => (int) round((2400 - 920) * 0.35), 'width' => 1600, 'height' => 920]);
});

it('crops with the faces of the photo at the height a render measured, and gives the faces it kept', function () {
    Photo::query()->update(['faces' => [
        ['x' => 0.45, 'y' => 0.6, 'width' => 0.1, 'height' => 0.07, 'score' => 0.9],
        ['x' => 0.1, 'y' => 0.05, 'width' => 0.01, 'height' => 0.007, 'score' => 0.6],
    ]]);

    $crops = app(FramePhotoCrops::class);
    $crop = $crops->forPhoto($this->photo, 1200, 700);

    expect($crop->height)->toBe(933)
        ->and($crop->y)->toBeGreaterThan(1000)
        ->and($crops->keptFaces($this->photo, $crop))->toHaveCount(1)
        ->and($crops->keptFaces($this->photo, $crop)[0]->x)->toBe(0.45);
});

it('crops a sample photo with its faces of faces.json', function () {
    $crop = app(FramePhotoCrops::class)->forPhoto('people/portrait-woman-full-length-field.jpg');

    expect($crop->kept)->toBe([0])
        ->and($crop->skipped)->toBeFalse();
});

it('gives the screen theme the crop as the position and size of the photo in the photo area', function () {
    expect(app(FramePhotoCrops::class)->style($this->photo))
        ->toBe('object-fit: fill; left: 0%; top: -56.304%; width: 100%; height: 260.87%')
        ->and(app(FramePhotoCrops::class)->style('missing.jpg'))->toBe('');
});
