<?php

use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Photos\Actions\SyncPhotosAction;
use App\Photos\AlbumLink;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeICloudAlbum;

uses(RefreshDatabase::class);

const HOLIDAYS = '0AbCdEfGhIjKlMnOpQrStUvWx';
const GRANDPARENTS = '0ZyXwVuTsRqPoNmLkJiHgFeDc';

beforeEach(function () {
    Http::preventStrayRequests();

    $this->travelTo(brussels('2026-12-10 04:30'));

    $this->album = (new FakeICloudAlbum)
        ->album(HOLIDAYS, 'Vakantie', [
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000001'),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000002', width: 72, height: 48),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000003'),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000004', video: true),
        ])
        ->fake();

    configureAlbums(HOLIDAYS);
});

function syncPhotos(): int
{
    return app(SyncPhotosAction::class)->execute(fn (string $line) => null);
}

function photoFile(string $number, string $code = HOLIDAYS): string
{
    return AlbumLink::key(FakeICloudAlbum::link($code))."/11111111-aaaa-4aaa-8aaa-00000000000{$number}.jpg";
}

it('downloads every photo of an album over several pages and leaves out the videos', function () {
    expect(syncPhotos())->toBe(0);

    $photo = Photo::query()->where('asset_id', '11111111-AAAA-4AAA-8AAA-000000000002')->sole();

    expect(Photo::query()->count())->toBe(3)
        ->and($photo->only(['file', 'width', 'height', 'faces', 'hidden']))->toBe(['file' => photoFile(2), 'width' => 72, 'height' => 48, 'faces' => null, 'hidden' => false])
        ->and(Storage::disk('photos')->files(AlbumLink::key(FakeICloudAlbum::link(HOLIDAYS))))->toHaveCount(3)
        ->and(PhotoAlbum::query()->sole()->only(['name', 'error']))->toBe(['name' => 'Vakantie', 'error' => null])
        ->and(collect($this->album->asked)->filter(fn (string $step) => str_starts_with($step, 'list'))->count())->toBe(2);
});

it('downloads only what changed and deletes what left the album, with its row', function () {
    syncPhotos();

    Photo::query()->update(['faces' => [], 'hidden' => true]);

    array_shift($this->album->albums[HOLIDAYS]['photos']);
    $this->album->albums[HOLIDAYS]['photos'][0]['version'] = '2';
    $this->album->asked = [];

    syncPhotos();

    expect($this->album->downloads())->toBe(1)
        ->and(Storage::disk('photos')->exists(photoFile(1)))->toBeFalse()
        ->and(Photo::query()->orderBy('asset_id')->get()->map->only(['asset_id', 'faces', 'hidden'])->all())->toBe([
            ['asset_id' => '11111111-AAAA-4AAA-8AAA-000000000002', 'faces' => null, 'hidden' => true],
            ['asset_id' => '11111111-AAAA-4AAA-8AAA-000000000003', 'faces' => [], 'hidden' => true],
        ]);
});

it('keeps the photos of an album that cannot be read or lists nothing, and says why', function (array $fail, string $error) {
    syncPhotos();

    $this->album->fail[HOLIDAYS] = $fail;

    expect(syncPhotos())->toBe(1)
        ->and(Photo::query()->count())->toBe(3)
        ->and(PhotoAlbum::query()->sole()->error)->toStartWith($error);
})->with([
    'an error' => [['query' => 503], 'iCloud answered HTTP 503 (INTERNAL_ERROR).'],
    'an empty listing' => [['empty' => true], 'iCloud listed no photos in this album.'],
]);

it('says that the link is no longer known', function () {
    configureAlbums(GRANDPARENTS);

    syncPhotos();

    expect(PhotoAlbum::query()->sole()->error)->toStartWith('iCloud does not know this album link.');
});

it('keeps going after a failed download and tries it again at the next sync', function () {
    $this->album->fail[HOLIDAYS] = ['download' => 410];

    expect(syncPhotos())->toBe(1)
        ->and(PhotoAlbum::query()->sole()->error)->toBe('3 of 3 photos could not be downloaded; the next sync tries them again.');

    unset($this->album->fail[HOLIDAYS]);

    expect(syncPhotos())->toBe(0)
        ->and(Photo::query()->count())->toBe(3)
        ->and(PhotoAlbum::query()->sole()->isFailing())->toBeFalse();
});

it('syncs each album on its own and shows the same picture of two albums once', function () {
    $this->album->album(GRANDPARENTS, 'Grootouders', [
        FakeICloudAlbum::photo('22222222-BBBB-4BBB-8BBB-000000000001', fingerprint: 'AF'.strtoupper(substr(md5('11111111-AAAA-4AAA-8AAA-000000000001'), 0, 26))),
    ]);
    $this->album->fail[HOLIDAYS] = ['resolve' => 500];

    configureAlbums(HOLIDAYS, GRANDPARENTS);

    expect(syncPhotos())->toBe(1);

    unset($this->album->fail[HOLIDAYS]);

    syncPhotos();

    expect(Photo::query()->count())->toBe(4)
        ->and(app(FramePhotos::class)->album())->toHaveCount(3);
});

it('deletes an album that left a valid config.yaml, never one of a broken config.yaml', function () {
    syncPhotos();

    writeConfigFile("photos:\n  albums: 12\n");

    syncPhotos();

    expect(Photo::query()->count())->toBe(3);

    configureAlbums();

    syncPhotos();

    expect(PhotoAlbum::query()->count())->toBe(0)
        ->and(Photo::query()->count())->toBe(0)
        ->and(Storage::disk('photos')->allFiles())->toBe([])
        ->and(app(FramePhotos::class)->album())->toBe([])
        ->and(app(FramePhotos::class)->samples()[0])->toBeInstanceOf(FramePhoto::class);
});
