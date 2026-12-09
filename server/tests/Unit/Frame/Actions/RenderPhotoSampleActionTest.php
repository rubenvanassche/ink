<?php

use App\Frame\Actions\RenderPhotoSampleAction;

it('dithers a photo to measured and adapted ink previews', function () {
    fakeFramesDisk();

    $rendered = app(RenderPhotoSampleAction::class)->execute('people/portrait-woman-close-smiling.jpg', 120, 69);

    expect(getimagesize($rendered->path('ink.png')))->toMatchArray([120, 69])
        ->and(getimagesize($rendered->path('ink-adapted.png')))->toMatchArray([120, 69]);
});

it('dithers a sample photo again when it was dithered with another photo tuning', function () {
    fakeFramesDisk();

    $action = app(RenderPhotoSampleAction::class);
    $rendered = $action->execute('people/portrait-woman-close-smiling.jpg', 120, 69);

    expect($rendered->details())->toBe(['photo_tuning' => 'careful']);

    $rendered->writeDetails([]);

    expect($action->execute('people/portrait-woman-close-smiling.jpg', 120, 69)->details())->toBe(['photo_tuning' => 'careful']);
});
