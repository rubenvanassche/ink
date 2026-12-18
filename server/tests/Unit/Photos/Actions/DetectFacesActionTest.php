<?php

use App\Photos\Actions\DetectFacesAction;
use App\Photos\Faces\ChromeFaceDetector;
use App\Photos\Faces\Face;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    [$this->first, $this->second] = storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 2);

    $this->detector = app(ChromeFaceDetector::class);
});

function detectFaces(bool $all = false, bool $samples = false): array
{
    return app(DetectFacesAction::class)->execute(fn (string $line) => null, $all, $samples);
}

it('stores the faces on the album photos that were not searched yet, and keeps a failed one for the next run', function () {
    $this->detector->answers[$this->first->framePhoto()->name] = [new Face(0.4, 0.3, 0.1, 0.08, 0.91)];
    $this->detector->answers[$this->second->framePhoto()->name] = null;

    expect(detectFaces())->toBe(['searched' => 2, 'failed' => 1])
        ->and($this->first->fresh()->faces)->toBe([['x' => 0.4, 'y' => 0.3, 'width' => 0.1, 'height' => 0.08, 'score' => 0.91]])
        ->and($this->second->fresh()->faces)->toBeNull();

    $this->detector->asked = [];

    detectFaces();

    expect($this->detector->asked)->toBe([$this->second->framePhoto()->name]);

    detectFaces(all: true);

    expect($this->detector->asked)->toHaveCount(3);
});

it('writes the faces of the sample photos to faces.json', function () {
    $path = resource_path('scenarios/photos/faces.json');
    $before = File::get($path);

    $this->detector->answers['foto-07.jpg'] = [new Face(0.5, 0.5, 0.1, 0.1, 0.9)];

    try {
        detectFaces(all: true, samples: true);

        expect(File::json($path)['foto-07.jpg'])->toBe([['x' => 0.5, 'y' => 0.5, 'width' => 0.1, 'height' => 0.1, 'score' => 0.9]])
            ->and(array_keys(File::json($path)))->toBe(array_keys(json_decode($before, true)));
    } finally {
        File::put($path, $before);
    }
});
