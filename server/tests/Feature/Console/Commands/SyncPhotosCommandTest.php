<?php

use App\Photos\AlbumLink;
use App\Photos\Faces\FaceDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeFaceDetector;
use Tests\Support\FakeICloudAlbum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    $this->album = (new FakeICloudAlbum)
        ->album('0AbCdEfGhIjKlMnOpQrStUvWx', 'Vakantie', [
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000001', takenAt: 1_790_000_000_000),
            FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000002', 'video'),
        ])
        ->fake();
});

it('reports every photo it downloads and a summary per album', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    $this->artisan('sync-photos')
        ->expectsOutput('Syncing album 1...')
        ->expectsOutput('  Downloading photo 1 of 1 (48 x 64, jpeg-medium, taken 2026-09-21)...')
        ->expectsOutput('Album 1 "Vakantie": 1 photo, 1 new, 0 removed, 1 video skipped.')
        ->assertSuccessful();
});

it('fails with the reason and never shows the link', function () {
    configureAlbums('0MisTypedLinkCodeXxXxXxXx');

    $this->artisan('sync-photos')
        ->expectsOutput('Album 1: iCloud does not know this album link. The album may have been deleted, its public website turned off in the Photos app, or the link in config.yaml is mistyped. The photos of the last sync stay.')
        ->doesntExpectOutputToContain('0MisTypedLinkCodeXxXxXxXx')
        ->assertFailed();
});

it('says that the frame shows the sample photos without albums', function () {
    $this->artisan('sync-photos')
        ->expectsOutput('No album is set in photos.albums of config.yaml, so the frame shows the sample photos.')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('searches the faces of new photos after the sync', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    $this->artisan('sync-photos')
        ->expectsOutputToContain('Searching faces in album photo ')
        ->expectsOutputToContain('Searched faces in ')
        ->assertSuccessful();

    expect(app(FaceDetector::class)->asked)->toContain('album/'.AlbumLink::key('https://photos.icloud.com/shared/album/0AbCdEfGhIjKlMnOpQrStUvWx').'/11111111-aaaa-4aaa-8aaa-000000000001.jpg');
});

it('still succeeds when the face detector cannot run', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    $detector = new FakeFaceDetector;
    $detector->unreachable = 'Connection refused';

    $this->app->instance(FaceDetector::class, $detector);

    $this->artisan('sync-photos')
        ->expectsOutput('Faces were not searched, the face detector could not run: Connection refused')
        ->assertSuccessful();
});
