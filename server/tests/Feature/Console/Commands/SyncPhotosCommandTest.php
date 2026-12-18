<?php

use App\Photos\Faces\ChromeFaceDetector;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeFaceDetector;
use Tests\Support\FakeICloudAlbum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    (new FakeICloudAlbum)->album('0AbCdEfGhIjKlMnOpQrStUvWx', 'Vakantie', [FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000001')])->fake();
});

it('syncs the albums and searches the faces of the new photos, never showing the link', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx', '0MisTypedLinkCodeXxXxXxXx');

    $this->artisan('sync-photos')
        ->expectsOutput('Album 1...')
        ->expectsOutput('  Downloading a photo taken 2026-09-21...')
        ->expectsOutput('  1 photos.')
        ->expectsOutput('Album 2...')
        ->expectsOutputToContain('iCloud does not know this album link.')
        ->expectsOutput('Searched faces in 1 photos, 0 failed.')
        ->doesntExpectOutputToContain('0MisTypedLinkCodeXxXxXxXx')
        ->assertFailed();

    expect(app(ChromeFaceDetector::class)->asked)->toHaveCount(1);
});

it('still succeeds when the face detector cannot run', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    $detector = new FakeFaceDetector;
    $detector->unreachable = 'Connection refused';

    $this->app->instance(ChromeFaceDetector::class, $detector);

    $this->artisan('sync-photos')
        ->expectsOutput('Faces were not searched: Connection refused')
        ->assertSuccessful();
});

it('runs every night at 04:30 local time', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'sync-photos'));

    $this->travelTo(brussels('2026-12-10 04:30'));

    expect($event->isDue(app()))->toBeTrue();
});
