<?php

use App\Frame\Rendering\SamplePhotos;
use App\Models\Photo;
use App\Photos\Actions\ChooseFramePhotoAction;
use App\Photos\AlbumLink;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const CHOICE_ALBUM = '0AbCdEfGhIjKlMnOpQrStUvWx';

function albumPhotoName(int $number): string
{
    return 'album/'.AlbumLink::key('https://photos.icloud.com/shared/album/'.CHOICE_ALBUM)."/photo-{$number}.jpg";
}

/** @return array<int, string> the photos of the hourly slots from 07:00 to 23:00, for `$days` days from 4 December */
function photosOfSlots(int $days = 1): array
{
    return collect(range(0, $days - 1))
        ->flatMap(fn (int $day) => array_map(fn (int $hour) => app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04')->addDays($day)->setTime($hour, 0)), range(7, 23)))
        ->all();
}

beforeEach(function () {
    configureAlbums(CHOICE_ALBUM);
});

it('shows every photo once per round in a random order, and never twice in a row', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 17);

    $slots = photosOfSlots(3);
    $all = array_map(albumPhotoName(...), range(1, 17));

    foreach (array_chunk($slots, 17) as $round) {
        expect($round)->toEqualCanonicalizing($all)->not->toBe($all);
    }

    foreach (range(1, count($slots) - 1) as $index) {
        expect($slots[$index])->not->toBe($slots[$index - 1]);
    }
});

it('alternates two photos', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 2);

    $slots = photosOfSlots();

    expect(array_unique(array_slice($slots, 0, 2)))->toHaveCount(2)
        ->and(array_values(array_unique($slots)))->toBe(array_slice($slots, 0, 2));

    foreach (range(1, count($slots) - 1) as $index) {
        expect($slots[$index])->not->toBe($slots[$index - 1]);
    }
});

it('gives the same photo for every moment of a slot, and another one for a button press', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 5);

    $slot = app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00'));
    $press = app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:40'), buttonPress: true);

    expect(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:59')))->toBe($slot)
        ->and($press)->not->toBe($slot)
        ->and(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:40'), buttonPress: true))->toBe($press);
});

it('shows the only photo on a button press', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 1);

    expect(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:40'), buttonPress: true))->toBe(albumPhotoName(1));
});

it('never shows a hidden photo or a photo the crop rule skips', function () {
    storeAlbumPhotos(CHOICE_ALBUM, 3, width: 1536, height: 2048);

    Photo::query()->where('asset_id', 'asset-2')->update(['hidden' => true]);
    Photo::query()->where('asset_id', 'asset-3')->update(['faces' => [
        ['x' => 0.6, 'y' => 0.2, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
        ['x' => 0.2, 'y' => 0.7, 'width' => 0.1, 'height' => 0.075, 'score' => 0.9],
    ]]);

    expect(array_unique(photosOfSlots()))->toBe([albumPhotoName(1)]);
});

it('shows the sample photos without usable album photos, and ignores albums no longer in config.yaml', function () {
    storeAlbumPhotos('0ZyXwVuTsRqPoNmLkJiHgFeDc', 2);

    expect(app(SamplePhotos::class)->all())->toContain(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00')));

    storeAlbumPhotos(CHOICE_ALBUM, 1);

    Photo::query()->update(['hidden' => true]);

    expect(app(SamplePhotos::class)->all())->toContain(app(ChooseFramePhotoAction::class)->execute(brussels('2026-12-04 15:00')));
});
