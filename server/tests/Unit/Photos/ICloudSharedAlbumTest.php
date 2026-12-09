<?php

use App\Photos\AlbumPhoto;
use App\Photos\ICloudSharedAlbum;
use App\Photos\PhotosException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeICloudAlbum;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->link = FakeICloudAlbum::link('0AbCdEfGhIjKlMnOpQrStUvWx');
    $this->reader = new ICloudSharedAlbum(30);
});

it('asks CloudKit with a plain text body and a browser user agent, and lists the album', function () {
    (new FakeICloudAlbum)->album('0AbCdEfGhIjKlMnOpQrStUvWx', 'Vakantie', [FakeICloudAlbum::photo('11111111-AAAA-4AAA-8AAA-000000000001')])->fake();

    $listing = $this->reader->read($this->link);

    expect($listing->name)->toBe('Vakantie')
        ->and($listing->photos)->toHaveCount(1)
        ->and($listing->photos[0])->rendition->toBe('jpeg-medium')->width->toBe(48)->height->toBe(64);

    Http::assertSent(fn (Request $request) => $request->hasHeader('Content-Type', 'text/plain')
        && str_starts_with($request->header('User-Agent')[0], 'Mozilla/5.0'));
});

it('says when the album asks for a sign in', function () {
    Http::fake(['ckdatabasews.icloud.com/*' => Http::response(['results' => [['requireAppleLogin' => true, 'zoneID' => []]]])]);

    expect(fn () => $this->reader->read($this->link))
        ->toThrow(PhotosException::class, 'iCloud asks for a sign in to see this album. Turn on "Public Website" for the album in the Photos app.');
});

it('never asks a partition host outside iCloud', function () {
    Http::fake(['ckdatabasews.icloud.com/*' => Http::response(['results' => [[
        'zoneID' => ['zoneName' => 'SharedCollection-x'],
        'share' => ['fields' => ['cloudkit.title' => ['value' => 'Vakantie']]],
        'anonymousPublicAccess' => ['token' => 'invented', 'databasePartition' => 'https://example.com:443'],
    ]]])]);

    expect(fn () => $this->reader->read($this->link))
        ->toThrow(PhotosException::class, 'iCloud pointed to the host example.com, which is not an iCloud host. Nothing is asked there.');
});

it('refuses a link that is not a shared album link without sending anything', function () {
    expect(fn () => $this->reader->read('https://example.com/album/0AbCdEfGhIjKlMnOpQrStUvWx'))
        ->toThrow(PhotosException::class, 'The album link in photos.albums is not a link of a shared album.');

    Http::assertNothingSent();
});

it('keeps nothing of a download that is cut short, is not a JPEG or comes from elsewhere', function (string $url, mixed $answer, string $error) {
    Http::fake(['*' => $answer]);

    $path = sys_get_temp_dir().'/familieframe-test-download-'.getmypid().'/photo.jpg';

    $photo = new AlbumPhoto('id', 'fingerprint', 'jpeg-medium', 'checksum', $url, 1000, 48, 64);

    expect(fn () => $this->reader->download($photo, $path))->toThrow(PhotosException::class, $error)
        ->and(File::exists($path))->toBeFalse()
        ->and(File::glob(dirname($path).'/*.part'))->toBe([]);

    File::deleteDirectory(dirname($path));
})->with([
    'cut short' => ['https://cvws.icloud-content.com/B/x/${f}', fn () => Http::response(str_repeat('x', 10)), 'A photo could not be downloaded: iCloud sent 10 bytes instead of 1000.'],
    'not a JPEG' => ['https://cvws.icloud-content.com/B/x/${f}', fn () => Http::response(str_repeat('x', 1000)), 'A photo could not be downloaded: the file is not a JPEG.'],
    'expired' => ['https://cvws.icloud-content.com/B/x/${f}', fn () => Http::response('', 403), 'A photo could not be downloaded: HTTP 403. The download link may have expired; the next sync tries again.'],
    'another host' => ['https://example.com/B/x/${f}', fn () => Http::response(''), 'iCloud pointed to the host example.com, which is not an iCloud host. Nothing is asked there.'],
]);
