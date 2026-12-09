<?php

use App\DataDisk\Actions\ApplyConfigFileAction;
use App\DataDisk\ConfigFileStatus;
use App\DataDisk\DataDisk;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Photos\Actions\SyncPhotosAction;
use App\Photos\AlbumLink;
use App\Photos\AlbumSync;
use App\Photos\FramePhotos;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeICloudAlbum;

uses(RefreshDatabase::class);

const HOLIDAYS = '0AbCdEfGhIjKlMnOpQrStUvWx';
const GRANDPARENTS = '0ZyXwVuTsRqPoNmLkJiHgFeDc';

beforeEach(function () {
    Http::preventStrayRequests();

    $this->album = (new FakeICloudAlbum)
        ->album(HOLIDAYS, 'Vakantie', [
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000001', takenAt: 1_790_000_000_000),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000002', 'jpeg', width: 72, height: 48, takenAt: 1_790_100_000_000),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000003', 'live', takenAt: 1_790_200_000_000),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000004', 'video'),
        ])
        ->fake();
});

function syncPhotos(string $moment = '2026-12-10 04:30'): array
{
    $sync = app(SyncPhotosAction::class)->execute(brussels($moment));

    return [$sync, collect($sync->albums)->keyBy(fn (AlbumSync $album) => $album->name ?? $album->key)];
}

function photosFolder(string $code = HOLIDAYS): string
{
    return DataDisk::fromConfig()->photosPath().'/'.AlbumLink::key(FakeICloudAlbum::link($code));
}

/** @return array<int, string> */
function storedPhotoIds(string $code = HOLIDAYS): array
{
    return Photo::query()
        ->whereRelation('album', 'key', AlbumLink::key(FakeICloudAlbum::link($code)))
        ->orderBy('asset_id')
        ->pluck('asset_id')
        ->all();
}

it('downloads every photo of a new album and stores what later rounds need', function () {
    configureAlbums(HOLIDAYS);

    [$sync, $albums] = syncPhotos();

    $photo = Photo::query()->where('asset_id', '11111111-AAAA-4AAA-8AAA-000000000002')->first();

    expect($albums['Vakantie'])
        ->listed->toBeTrue()
        ->added->toBe(3)
        ->skippedVideos->toBe(1)
        ->error->toBeNull()
        ->and($sync->cleanedUp)->toBeTrue()
        ->and(storedPhotoIds())->toBe([
            '11111111-AAAA-4AAA-8AAA-000000000001',
            '11111111-AAAA-4AAA-8AAA-000000000002',
            '11111111-AAAA-4AAA-8AAA-000000000003',
        ])
        ->and($photo->file)->toBe(AlbumLink::key(FakeICloudAlbum::link(HOLIDAYS)).'/11111111-aaaa-4aaa-8aaa-000000000002.jpg')
        ->and($photo->rendition)->toBe('original')
        ->and([$photo->width, $photo->height])->toBe([72, 48])
        ->and($photo->bytes)->toBe(filesize(photosFolder().'/11111111-aaaa-4aaa-8aaa-000000000002.jpg'))
        ->and($photo->taken_at->toIso8601String())->toBe(CarbonImmutable::createFromTimestampMsUTC(1_790_100_000_000)->toIso8601String())
        ->and($photo->first_seen_at->equalTo(brussels('2026-12-10 04:30')))->toBeTrue()
        ->and(Photo::query()->where('asset_id', '11111111-AAAA-4AAA-8AAA-000000000001')->value('rendition'))->toBe('jpeg-medium')
        ->and(File::files(photosFolder()))->toHaveCount(3)
        ->and(PhotoAlbum::query()->first())->name->toBe('Vakantie')->skipped_videos->toBe(1);
});

it('reads a listing over several pages', function () {
    $this->album->pageSize = 1;

    configureAlbums(HOLIDAYS);

    syncPhotos();

    expect(storedPhotoIds())->toHaveCount(3)
        ->and(collect($this->album->asked)->filter(fn (string $step) => str_starts_with($step, 'list'))->count())->toBe(4);
});

it('takes the medium JPEG of a JPEG original that is turned in its EXIF data', function () {
    $this->album->albums[HOLIDAYS]['photos'][1]['orientation'] = 6;

    configureAlbums(HOLIDAYS);

    syncPhotos();

    expect(Photo::query()->where('asset_id', '11111111-AAAA-4AAA-8AAA-000000000002')->value('rendition'))->toBe('jpeg-medium');
});

it('downloads nothing when nothing changed', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    $this->album->asked = [];

    [, $albums] = syncPhotos('2026-12-11 04:30');

    expect($albums['Vakantie'])->unchanged->toBe(3)->added->toBe(0)->removed->toBe(0)
        ->and($this->album->downloads())->toBe(0)
        ->and(Photo::query()->first()->first_seen_at->equalTo(brussels('2026-12-10 04:30')))->toBeTrue();
});

it('deletes a photo that left the album and keeps the others', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    array_shift($this->album->albums[HOLIDAYS]['photos']);

    [, $albums] = syncPhotos('2026-12-11 04:30');

    expect($albums['Vakantie'])->removed->toBe(1)->unchanged->toBe(2)
        ->and(storedPhotoIds())->not->toContain('11111111-AAAA-4AAA-8AAA-000000000001')
        ->and(File::exists(photosFolder().'/11111111-aaaa-4aaa-8aaa-000000000001.jpg'))->toBeFalse()
        ->and(File::files(photosFolder()))->toHaveCount(2);
});

it('downloads a photo again when iCloud serves another file for it, such as after an edit', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    $before = File::get(photosFolder().'/11111111-aaaa-4aaa-8aaa-000000000001.jpg');

    $this->album->albums[HOLIDAYS]['photos'][0]['version'] = '2';

    [, $albums] = syncPhotos('2026-12-11 04:30');

    expect($albums['Vakantie'])->replaced->toBe(1)->unchanged->toBe(2)
        ->and(File::get(photosFolder().'/11111111-aaaa-4aaa-8aaa-000000000001.jpg'))->not->toBe($before)
        ->and(Photo::query()->where('asset_id', '11111111-AAAA-4AAA-8AAA-000000000001')->first()->first_seen_at->equalTo(brussels('2026-12-10 04:30')))->toBeTrue();
});

it('keeps the local copy when the album cannot be read', function (array $fail, string $error) {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    $this->album->fail[HOLIDAYS] = $fail;

    [$sync, $albums] = syncPhotos('2026-12-11 04:30');

    $album = PhotoAlbum::query()->first();

    expect($albums['Vakantie'])
        ->listed->toBeFalse()
        ->error->toBe($error)
        ->and($sync->cleanedUp)->toBeFalse()
        ->and(storedPhotoIds())->toHaveCount(3)
        ->and(File::files(photosFolder()))->toHaveCount(3)
        ->and($album->error)->toBe($error)
        ->and($album->failed_at->equalTo(brussels('2026-12-11 04:30')))->toBeTrue()
        ->and($album->synced_at->equalTo(brussels('2026-12-10 04:30')))->toBeTrue();
})->with([
    'iCloud fails' => [['resolve' => 503], 'iCloud answered HTTP 503 (INTERNAL_ERROR) when asked for the album.'],
    'the listing fails' => [['query' => 500], 'iCloud answered HTTP 500 (INTERNAL_ERROR) when asked for the photos of the album.'],
    'an empty listing' => [['empty' => true], 'iCloud listed no photos in this album. An empty answer never deletes the local copy: the photos of the last sync stay. To stop showing this album, remove it from photos.albums in config.yaml.'],
    'an incomplete listing' => [['count' => 9], 'iCloud listed 4 items but counts 9 in this album, so the listing is incomplete. The photos of the last sync stay.'],
]);

it('says that the link is no longer known when the album was deleted or its link revoked', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    unset($this->album->albums[HOLIDAYS]);

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync->albums[0]->error)->toBe('iCloud does not know this album link. The album may have been deleted, its public website turned off in the Photos app, or the link in config.yaml is mistyped. The photos of the last sync stay.')
        ->and($sync->albums[0]->error)->not->toContain(HOLIDAYS)
        ->and(storedPhotoIds())->toHaveCount(3);
});

it('keeps the earlier copy of a photo whose download fails and tries again at the next sync', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    $this->album->albums[HOLIDAYS]['photos'][0]['version'] = '2';
    $this->album->albums[HOLIDAYS]['photos'][] = FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000005');
    $this->album->fail[HOLIDAYS] = ['download' => 403];

    [, $albums] = syncPhotos('2026-12-11 04:30');

    expect($albums['Vakantie'])->failedDownloads->toBe(2)->unchanged->toBe(2)
        ->and($albums['Vakantie']->error)->toStartWith('2 of 4 photos could not be downloaded')
        ->and(storedPhotoIds())->toHaveCount(3)
        ->and(File::exists(photosFolder().'/11111111-aaaa-4aaa-8aaa-000000000001.jpg'))->toBeTrue()
        ->and(File::glob(photosFolder().'/*.part'))->toBe([]);

    unset($this->album->fail[HOLIDAYS]);

    [, $albums] = syncPhotos('2026-12-12 04:30');

    expect($albums['Vakantie'])->added->toBe(1)->replaced->toBe(1)->error->toBeNull()
        ->and(storedPhotoIds())->toHaveCount(4);
});

it('syncs each album on its own, so a failing album keeps its photos and does not stop the other', function () {
    $this->album->album(GRANDPARENTS, 'Opa en oma', [
        FakeICloudAlbum::photo('22222222-BBBB-4BBB-8BBB-000000000001'),
    ]);

    configureAlbums(HOLIDAYS, GRANDPARENTS);

    syncPhotos();

    $this->album->fail[HOLIDAYS] = ['resolve' => 503];
    $this->album->albums[GRANDPARENTS]['photos'][] = FakeICloudAlbum::photo('22222222-BBBB-4BBB-8BBB-000000000002');

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync->albums[0]->listed)->toBeFalse()
        ->and($sync->albums[1])->name->toBe('Opa en oma')->added->toBe(1)->unchanged->toBe(1)
        ->and(storedPhotoIds(HOLIDAYS))->toHaveCount(3)
        ->and(storedPhotoIds(GRANDPARENTS))->toHaveCount(2);
});

it('deletes the photos of an album removed from config.yaml once every album in it was read', function () {
    $this->album->album(GRANDPARENTS, 'Opa en oma', [FakeICloudAlbum::photo('22222222-BBBB-4BBB-8BBB-000000000001')]);

    configureAlbums(HOLIDAYS, GRANDPARENTS);

    syncPhotos();

    configureAlbums(GRANDPARENTS);

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync)->cleanedUp->toBeTrue()->removedAlbums->toBe(1)->removedAlbumPhotos->toBe(3)
        ->and(PhotoAlbum::query()->pluck('name')->all())->toBe(['Opa en oma'])
        ->and(Photo::query()->count())->toBe(1)
        ->and(File::exists(photosFolder(HOLIDAYS)))->toBeFalse()
        ->and(File::files(photosFolder(GRANDPARENTS)))->toHaveCount(1);
});

it('keeps the photos of a removed album while another album fails, such as a mistyped link', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    configureAlbums('0MisTypedLinkCodeXxXxXxXx');

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync)->cleanedUp->toBeFalse()->removedAlbums->toBe(0)
        ->and($sync->cleanupSkipped)->toBe('Not every album could be read, so photos of removed albums and stray files stay until a sync reads every album.')
        ->and(storedPhotoIds(HOLIDAYS))->toHaveCount(3)
        ->and(File::files(photosFolder(HOLIDAYS)))->toHaveCount(3)
        ->and(app(FramePhotos::class)->albumPhotos())->toBe([]);
});

it('deletes nothing outside the albums while config.yaml has errors', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    File::put(photosFolder().'/by-hand.jpg', 'x');

    writeConfigFile("photos:\n  albums:\n    - https://photos.icloud.com/shared/album/".HOLIDAYS."\nbroken_key: 1\n");
    app()->instance(ConfigFileStatus::class, app(ApplyConfigFileAction::class)->execute());

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync->cleanedUp)->toBeFalse()
        ->and($sync->cleanupSkipped)->toBe('config.yaml has errors, so nothing outside the albums is deleted.')
        ->and(File::exists(photosFolder().'/by-hand.jpg'))->toBeTrue();
});

it('deletes files in the photos folder that no album owns', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    $root = DataDisk::fromConfig()->photosPath();

    File::put("{$root}/by-hand.jpg", 'x');
    File::ensureDirectoryExists("{$root}/old-folder");
    File::put("{$root}/old-folder/photo.jpg", 'x');
    File::put(photosFolder().'/left-over.jpg.123.part', 'x');

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync->strayFiles)->toBe(3)
        ->and(File::exists("{$root}/by-hand.jpg"))->toBeFalse()
        ->and(File::exists("{$root}/old-folder"))->toBeFalse()
        ->and(File::files(photosFolder()))->toHaveCount(3);
});

it('deletes the photos of every album when the last album leaves a valid config.yaml', function () {
    configureAlbums(HOLIDAYS);

    syncPhotos();

    configureAlbums();

    [$sync] = syncPhotos('2026-12-11 04:30');

    expect($sync)->cleanedUp->toBeTrue()->removedAlbumPhotos->toBe(3)
        ->and(Photo::query()->count())->toBe(0)
        ->and(File::allFiles(DataDisk::fromConfig()->photosPath()))->toBe([]);
});

it('stores the same picture of two albums in both, and the frame shows it once', function () {
    $shared = FakeICloudAlbum::photo('22222222-BBBB-4BBB-8BBB-000000000001', fingerprint: 'AFSAMEPICTUREINBOTHALBUMS00');

    $this->album->albums[HOLIDAYS]['photos'][] = FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000009', fingerprint: 'AFSAMEPICTUREINBOTHALBUMS00', takenAt: 1_789_000_000_000);
    $this->album->album(GRANDPARENTS, 'Opa en oma', [$shared]);

    configureAlbums(HOLIDAYS, GRANDPARENTS);

    syncPhotos();

    $framePhotos = app(FramePhotos::class)->albumPhotos();

    expect(Photo::query()->where('fingerprint', 'AFSAMEPICTUREINBOTHALBUMS00')->count())->toBe(2)
        ->and($framePhotos)->toHaveCount(4)
        ->and($framePhotos[0])->toBe('album/'.AlbumLink::key(FakeICloudAlbum::link(HOLIDAYS)).'/11111111-aaaa-4aaa-8aaa-000000000009.jpg');
});
