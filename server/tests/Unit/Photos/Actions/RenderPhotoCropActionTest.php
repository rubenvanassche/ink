<?php

use App\Frame\Actions\DitherPhotoWithCacheAction;
use App\Photos\Actions\RenderPhotoCropAction;
use App\Photos\Crop\PhotoCrop;
use App\Photos\FramePhoto;

beforeEach(function () {
    $this->photo = FramePhoto::sample('people/portrait-woman-close-smiling.jpg');
});

it('dithers the crop at the photo area of the frame once and reuses the picture', function () {
    $crop = new PhotoCrop(0, 100, 2400, 1380);

    $rendered = app(RenderPhotoCropAction::class)->execute($this->photo, $crop);

    expect(getimagesize($rendered->path('ink-adapted.png'))[0])->toBe(1200)
        ->and(getimagesize($rendered->path('ink-adapted.png'))[1])->toBe(690);

    $this->mock(DitherPhotoWithCacheAction::class)
        ->shouldReceive('key')->andReturn(basename($rendered->directory))
        ->shouldNotReceive('execute');

    expect(app(RenderPhotoCropAction::class)->execute($this->photo, $crop)->directory)->toBe($rendered->directory);
});

it('renders another picture for another crop', function () {
    $first = app(RenderPhotoCropAction::class)->execute($this->photo, new PhotoCrop(0, 100, 2400, 1380));
    $second = app(RenderPhotoCropAction::class)->execute($this->photo, new PhotoCrop(0, 200, 2400, 1380));

    expect($second->directory)->not->toBe($first->directory);
});

it('renders another picture for another photo tuning and uses the default tuning without one', function () {
    $crop = new PhotoCrop(0, 100, 2400, 1380);

    $default = app(RenderPhotoCropAction::class)->execute($this->photo, $crop);
    $current = app(RenderPhotoCropAction::class)->execute($this->photo, $crop, 'current');
    $careful = app(RenderPhotoCropAction::class)->execute($this->photo, $crop, 'careful');

    expect($current->directory)->toBe($default->directory)
        ->and($careful->directory)->not->toBe($default->directory);
});
