<?php

use App\Models\PhotoFaces;
use App\Photos\Crop\FramePhotoCrops;
use App\Photos\FramePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->photo = 'people/portrait-woman-full-length-field.jpg';
});

it('crops a sample photo without stored faces like one without faces', function () {
    $crop = app(FramePhotoCrops::class)->forPhoto($this->photo);

    expect([$crop->x, $crop->y, $crop->width, $crop->height])->toBe([0, (int) round((2400 - 920) * 0.35), 1600, 920])
        ->and($crop->withFaces)->toBeFalse();
});

it('crops with the faces stored for the current file at the height a render measured', function () {
    PhotoFaces::query()->create([
        'photo' => $this->photo,
        'file_signature' => FramePhoto::signatureOf($this->photo),
        'detector' => 'fake-detector-1',
        'faces' => [['x' => 0.45, 'y' => 0.6, 'width' => 0.1, 'height' => 0.07, 'score' => 0.9]],
        'detected_at' => now(),
    ]);

    $crop = app(FramePhotoCrops::class)->forPhoto($this->photo, 1200, 700);

    expect($crop->withFaces)->toBeTrue()
        ->and($crop->height)->toBe(933)
        ->and($crop->y)->toBeGreaterThan(1000);
});

it('gives the faces the crop kept, for the dithering', function () {
    PhotoFaces::query()->create([
        'photo' => $this->photo,
        'file_signature' => FramePhoto::signatureOf($this->photo),
        'detector' => 'fake-detector-1',
        'faces' => [
            ['x' => 0.45, 'y' => 0.6, 'width' => 0.1, 'height' => 0.07, 'score' => 0.9],
            ['x' => 0.1, 'y' => 0.05, 'width' => 0.01, 'height' => 0.007, 'score' => 0.6],
        ],
        'detected_at' => now(),
    ]);

    $crops = app(FramePhotoCrops::class);
    $faces = $crops->keptFaces($this->photo, $crops->forPhoto($this->photo));

    expect($faces)->toHaveCount(1)
        ->and($faces[0]->x)->toBe(0.45)
        ->and($crops->keptFaces('people/portrait-woman-close-smiling.jpg', $crops->forPhoto('people/portrait-woman-close-smiling.jpg')))->toBe([]);
});

it('ignores faces of an earlier file', function () {
    PhotoFaces::query()->create([
        'photo' => $this->photo,
        'file_signature' => 'another-file',
        'detector' => 'fake-detector-1',
        'faces' => [['x' => 0.45, 'y' => 0.6, 'width' => 0.1, 'height' => 0.07, 'score' => 0.9]],
        'detected_at' => now(),
    ]);

    expect(app(FramePhotoCrops::class)->faces($this->photo))->toBeNull();
});

it('gives the screen theme the crop as the position and size of the photo in the photo area', function () {
    expect(app(FramePhotoCrops::class)->style($this->photo))
        ->toBe('object-fit: fill; left: 0%; top: -56.304%; width: 100%; height: 260.87%');
});

it('gives no style for a photo that is not there', function () {
    expect(app(FramePhotoCrops::class)->style('missing.jpg'))->toBe('');
});
