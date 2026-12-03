<?php

use App\Frame\Rendering\SamplePhotos;

it('shows every sample photo as original and in inks', function () {
    fakeRenders();

    $response = $this->get(route('preview.faces.index'))->assertOk();

    expect(app(SamplePhotos::class)->all())->toHaveCount(14);

    foreach (app(SamplePhotos::class)->all() as $photo) {
        $response->assertSee(route('scenarioPhotos.show', ['path' => $photo]), false)
            ->assertSee("photos/{$photo}/ink-adapted.png", false);
    }
});
