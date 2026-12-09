<?php

use App\Frame\Rendering\SamplePhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the sample photos while no album photo is synced', function () {
    $response = $this->get(route('preview.photos.index'))
        ->assertOk()
        ->assertSee('No album photo is synced, so the frame chooses from the sample photos.')
        ->assertDontSee('Never show this photo');

    foreach (app(SamplePhotos::class)->all() as $photo) {
        $response->assertSee(route('scenarioPhotos.show', ['path' => $photo], false), false);
    }
});

it('shows every album photo with its faces, its crop, whether it is usable and the button', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');
    [$first, $second, $third] = storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 3, width: 1536, height: 2048);

    $second->update(['faces' => [
        ['x' => 0.6, 'y' => 0.2, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
        ['x' => 0.2, 'y' => 0.7, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
    ]]);
    $third->update(['hidden' => true]);

    $this->get(route('preview.photos.index'))
        ->assertOk()
        ->assertSeeInOrder(['Photo 1', 'Usable', 'Faces not searched yet', 'Never show this photo', 'Photo 2', 'Skipped: the faces do not fit above the band', '2 faces', 'Photo 3', 'Never shown', 'Show again'])
        ->assertSee('stroke="#18C25A"', false)
        ->assertSee(route('preview.hiddenPhotos.store', $first, false), false)
        ->assertDontSee('No album photo is synced');
});

it('is linked from every preview page', function () {
    $this->get(route('preview.index'))->assertSee(route('preview.photos.index'), false);
});
