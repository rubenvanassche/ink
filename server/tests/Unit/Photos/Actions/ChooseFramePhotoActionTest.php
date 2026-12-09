<?php

use App\Frame\Rendering\SamplePhotos;
use App\Models\HiddenPhoto;
use App\Models\PhotoFaces;
use App\Models\PhotoShowing;
use App\Photos\Actions\ChooseFramePhotoAction;
use App\Photos\AlbumLink;
use App\Photos\FramePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

const CHOICE_ALBUM = '0AbCdEfGhIjKlMnOpQrStUvWx';

function albumPhotoName(int $number): string
{
    return 'album/'.AlbumLink::key('https://photos.icloud.com/shared/album/'.CHOICE_ALBUM)."/photo-{$number}.jpg";
}

/** Draws the device frames of consecutive slots, an hour apart from 07:00 on 4 December. */
function drawSlots(int $count, string $from = '2026-12-04 07:00'): array
{
    return collect(range(0, $count - 1))
        ->map(fn (int $hour) => app(ChooseFramePhotoAction::class)->execute(brussels($from)->addHours($hour), record: true))
        ->all();
}

beforeEach(function () {
    configureAlbums(CHOICE_ALBUM);
});

it('shows every photo once before any photo shows again', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 5);

    $slots = drawSlots(15);

    foreach (array_chunk($slots, 5) as $round) {
        expect($round)->toEqualCanonicalizing(array_map(fn (int $number) => albumPhotoName($number), range(1, 5)));
    }

    expect(PhotoShowing::query()->pluck('round')->unique()->values()->all())->toBe([0, 1, 2]);
});

it('draws in a random order, not in the order the photos were taken', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 8);

    expect(drawSlots(8))->not->toBe(array_map(fn (int $number) => albumPhotoName($number), range(1, 8)));
});

it('never starts a round with the photo that ended the last one', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 3);

    $slots = drawSlots(30);

    foreach (range(1, 29) as $index) {
        expect($slots[$index])->not->toBe($slots[$index - 1]);
    }
});

it('shows the same photo when a slot is rendered again', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 6);

    $first = drawSlots(3);

    expect(drawSlots(3))->toBe($first)
        ->and(PhotoShowing::query()->count())->toBe(3);
});

it('makes the same draws for the same history', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 6);

    $first = drawSlots(6);

    PhotoShowing::query()->delete();

    expect(drawSlots(6))->toBe($first);
});

it('lets a photo added during a round join that round', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 3);

    $before = drawSlots(2);

    storeAlbumPhotos(CHOICE_ALBUM, 4);

    $after = drawSlots(2, '2026-12-04 09:00');

    expect([...$before, ...$after])->toEqualCanonicalizing(array_map(fn (int $number) => albumPhotoName($number), range(1, 4)));
});

it('draws a slot again when its photo was removed from the album', function () {
    $photos = storeAlbumPhotos(CHOICE_ALBUM, 3);

    $shown = app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 07:00'), record: true);

    $removed = collect($photos)->first(fn ($photo) => $photo->framePhoto() === $shown);

    File::delete(FramePhoto::pathOf($shown));
    $removed->delete();

    expect(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 07:00'), record: true))->not->toBe($shown)
        ->and(PhotoShowing::query()->count())->toBe(1);
});

it('never shows a hidden photo', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 3);

    HiddenPhoto::query()->create(['key' => 'album:fingerprint-2', 'hidden_at' => now()]);

    expect(drawSlots(10))->not->toContain(albumPhotoName(2));
});

it('never shows a photo the crop rule skips', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 3, width: 1536, height: 2048);

    PhotoFaces::query()->create([
        'photo' => albumPhotoName(3),
        'file_signature' => FramePhoto::signatureOf(albumPhotoName(3)),
        'detector' => 'fake-detector-1',
        'faces' => [
            ['x' => 0.6, 'y' => 0.2, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
            ['x' => 0.2, 'y' => 0.7, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
        ],
        'detected_at' => now(),
    ]);

    expect(drawSlots(10))->not->toContain(albumPhotoName(3));
});

it('shows another photo than the slot frame of the hour on a button press', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 2);

    $slot = app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00'), record: true);

    foreach (['2026-12-04 15:01', '2026-12-04 15:17:30', '2026-12-04 15:59:59'] as $moment) {
        expect(app(ChooseFramePhotoAction::class)->execute(brussels($moment), buttonPress: true, record: true))->not->toBe($slot);
    }
});

it('shows the only photo on a button press when the album holds one', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 1);

    app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00'), record: true);

    expect(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:17'), buttonPress: true, record: true))->toBe(albumPhotoName(1));
});

it('stores nothing for the time travel page, and shows there what a device frame showed', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 4);

    $peek = app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00'));

    expect(PhotoShowing::query()->count())->toBe(0)
        ->and($peek)->toStartWith('album/');

    $shown = app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 16:00'), record: true);

    expect(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 16:00')))->toBe($shown);
});

it('keeps the sample photos while no album photo is synced, and ignores albums no longer in config.yaml', function () {
    storeAlbumPhotos('0ZyXwVuTsRqPoNmLkJiHgFeDc', 2);

    expect(app(SamplePhotos::class)->all())->toContain(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00'), record: true));
});

it('falls back to the sample photos when every album photo is hidden', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 1);

    HiddenPhoto::query()->create(['key' => 'album:fingerprint-1', 'hidden_at' => now()]);

    expect(app(SamplePhotos::class)->all())->toContain(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00'), record: true));
});
