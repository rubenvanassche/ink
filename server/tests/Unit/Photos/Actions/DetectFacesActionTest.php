<?php

use App\Frame\Rendering\SamplePhotos;
use App\Models\PhotoFaces;
use App\Photos\Actions\DetectFacesAction;
use App\Photos\AlbumLink;
use App\Photos\Faces\DetectedFaces;
use App\Photos\Faces\Face;
use App\Photos\Faces\FaceDetector;
use App\Photos\FramePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\FakeFaceDetector;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->detector = new FakeFaceDetector;

    $this->app->instance(FaceDetector::class, $this->detector);

    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');
    storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 2);

    $this->first = 'album/'.AlbumLink::key('https://photos.icloud.com/shared/album/0AbCdEfGhIjKlMnOpQrStUvWx').'/photo-1.jpg';
});

it('searches the album photos and the sample photos and stores their faces', function () {
    $this->detector->answers[$this->first] = new DetectedFaces(2048, 1536, [new Face(0.4, 0.3, 0.1, 0.08, 0.91)], 812);

    $summary = app(DetectFacesAction::class)->execute();

    $stored = PhotoFaces::query()->where('photo', $this->first)->sole();

    expect($summary)->toBe(['searched' => 2 + count(app(SamplePhotos::class)->all()), 'failed' => 0, 'faces' => 1])
        ->and($this->detector->asked)->toContain($this->first, ...app(SamplePhotos::class)->all())
        ->and($stored->faces)->toBe([['x' => 0.4, 'y' => 0.3, 'width' => 0.1, 'height' => 0.08, 'score' => 0.91]])
        ->and($stored->detector)->toBe('fake-detector-1')
        ->and($stored->file_signature)->toBe(FramePhoto::signatureOf($this->first))
        ->and([$stored->width, $stored->height, $stored->duration_ms])->toBe([2048, 1536, 812]);
});

it('searches only photos without faces of their current file and of the current detector', function () {
    app(DetectFacesAction::class)->execute();

    $this->detector->asked = [];

    expect(app(DetectFacesAction::class)->execute()['searched'])->toBe(0);

    touch(FramePhoto::pathOf($this->first), time() + 10);
    clearstatcache();

    app(DetectFacesAction::class)->execute();

    expect($this->detector->asked)->toBe([$this->first]);

    $this->detector->detector = 'fake-detector-2';
    $this->detector->asked = [];

    app(DetectFacesAction::class)->execute();

    expect($this->detector->asked)->toHaveCount(2 + count(app(SamplePhotos::class)->all()));
});

it('searches every photo again when asked to', function () {
    app(DetectFacesAction::class)->execute();

    $this->detector->asked = [];

    expect(app(DetectFacesAction::class)->execute(all: true)['searched'])->toBe(2 + count(app(SamplePhotos::class)->all()));
});

it('stores a failed search and tries it again next time', function () {
    $this->detector->answers[$this->first] = new DetectedFaces(error: 'Image decode failed');

    expect(app(DetectFacesAction::class)->execute()['failed'])->toBe(1)
        ->and(PhotoFaces::query()->where('photo', $this->first)->sole()->only('faces', 'error'))->toBe(['faces' => null, 'error' => 'Image decode failed']);

    unset($this->detector->answers[$this->first]);
    $this->detector->asked = [];

    app(DetectFacesAction::class)->execute();

    expect($this->detector->asked)->toBe([$this->first]);
});

it('reports each photo before it is searched and never names the file of an album photo', function () {
    $lines = [];

    app(DetectFacesAction::class)->execute(output: function (string $line) use (&$lines) {
        $lines[] = $line;
    });

    expect($lines[0])->toStartWith('Searching faces in album photo ')
        ->and(implode("\n", $lines))->not->toContain('photo-1.jpg')
        ->and($lines)->toContain('Searching faces in sample photo '.app(SamplePhotos::class)->all()[0].'...');
});

it('stops when the detector cannot be reached', function () {
    $this->detector->unreachable = 'Chrome is not running';

    app(DetectFacesAction::class)->execute();
})->throws(RuntimeException::class, 'Chrome is not running');

it('ignores files of the photos folder that are not photos of the frame', function () {
    File::put(dirname(FramePhoto::pathOf($this->first)).'/stray.jpg', 'jpeg');

    app(DetectFacesAction::class)->execute();

    expect(collect($this->detector->asked)->filter(fn (string $name) => str_contains($name, 'stray')))->toBeEmpty();
});
