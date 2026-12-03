<?php

use App\Frame\Actions\RenderPhotoSampleAction;
use Illuminate\Support\Facades\Storage;

it('dithers a photo to measured and adapted ink previews', function () {
    Storage::fake('frames');

    $rendered = app(RenderPhotoSampleAction::class)->execute('people/portrait-woman-close-smiling.jpg', 120, 69);

    expect(getimagesize($rendered->path('ink.png')))->toMatchArray([120, 69])
        ->and(getimagesize($rendered->path('ink-adapted.png')))->toMatchArray([120, 69]);
});
