<?php

use App\Frame\Rendering\RenderedFrame;
use App\Frame\Rendering\SamplePhotos;
use App\Models\HiddenPhoto;
use App\Models\PhotoFaces;
use App\Models\PhotoShowing;
use App\Photos\Actions\RenderPhotoCropAction;
use App\Photos\FramePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->mock(RenderPhotoCropAction::class)
        ->shouldReceive('execute')
        ->andReturnUsing(fn (FramePhoto $photo) => new RenderedFrame('photo-crops/'.md5($photo->name)));
});

it('shows the sample photos while no album photo is synced', function () {
    $response = $this->get(route('preview.photos.index'))
        ->assertOk()
        ->assertSee('No album photo is synced, so the frame chooses from the sample photos.');

    foreach (app(SamplePhotos::class)->all() as $photo) {
        $response->assertSee(route('scenarioPhotos.show', ['path' => $photo], false), false)
            ->assertSee('photo-crops/'.md5($photo).'/ink-adapted.png', false);
    }
});

it('shows every album photo with its faces, its crop, why it is skipped, when it was shown and the button', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');
    [$first, $second] = storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 2, width: 1536, height: 2048);

    PhotoFaces::query()->create([
        'photo' => $second->framePhoto(),
        'file_signature' => FramePhoto::signatureOf($second->framePhoto()),
        'detector' => 'fake-detector-1',
        'faces' => [
            ['x' => 0.6, 'y' => 0.2, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
            ['x' => 0.2, 'y' => 0.7, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
        ],
        'duration_ms' => 812,
        'detected_at' => now(),
    ]);

    PhotoShowing::query()->create(['slot' => 'slot:x', 'photo' => $first->framePhoto(), 'photo_key' => 'album:fingerprint-1', 'round' => 0, 'shown_at' => '2026-12-04 14:00:00']);

    $this->get(route('preview.photos.index'))
        ->assertOk()
        ->assertSee('2, of which 1 usable')
        ->assertSee('Skipped: The faces do not fit together in the photo area')
        ->assertSee('Not searched yet, cropped without faces')
        ->assertSee('1 in the crop, 1 left out')
        ->assertSee('Fri 4 Dec 2026 15:00')
        ->assertSee('1536 × 883 at 0, ', false)
        ->assertSee('name="key" value="album:fingerprint-1"', false)
        ->assertSee('Never show this photo')
        ->assertDontSee('No album photo is synced');
});

it('shows a hidden photo with the button to show it again', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');
    storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 1);

    HiddenPhoto::query()->create(['key' => 'album:fingerprint-1', 'hidden_at' => '2026-12-02 09:30:00']);

    $this->get(route('preview.photos.index'))
        ->assertOk()
        ->assertSee('Never shown (since 2 Dec 2026 10:30)')
        ->assertSee('Show again')
        ->assertSee('name="_method" value="delete"', false);
});

it('is linked from the preview index', function () {
    $this->get(route('preview.index'))->assertSee(route('preview.photos.index'), false);
});

it('dithers the crops with the photo tuning of the query and links to the others', function () {
    $this->mock(RenderPhotoCropAction::class)
        ->shouldReceive('execute')
        ->withArgs(fn (FramePhoto $photo, $crop, ?string $tuning) => $tuning === 'plain')
        ->andReturnUsing(fn (FramePhoto $photo) => new RenderedFrame('photo-crops/'.md5($photo->name)));

    $this->get(route('preview.photos.index', ['photo_tuning' => 'plain']))
        ->assertOk()
        ->assertSee('<strong>Plain: the dithering before the tunings</strong>', false)
        ->assertSee(route('preview.photos.index', ['photo_tuning' => 'stronger']), false);
});

it('refuses an unknown photo tuning', function () {
    $this->get(route('preview.photos.index', ['photo_tuning' => 'nonsense']))->assertSessionHasErrors('photo_tuning');
});

it('dithers the crops with the default photo tuning, careful, without a query', function () {
    $this->mock(RenderPhotoCropAction::class)
        ->shouldReceive('execute')
        ->withArgs(fn (FramePhoto $photo, $crop, ?string $tuning) => $tuning === 'careful')
        ->andReturnUsing(fn (FramePhoto $photo) => new RenderedFrame('photo-crops/'.md5($photo->name)));

    $this->get(route('preview.photos.index'))
        ->assertOk()
        ->assertSee('<strong>Careful: calm shadows, 40 percent white balance</strong>', false)
        ->assertSee(route('preview.photos.index', ['photo_tuning' => 'plain']), false);
});
