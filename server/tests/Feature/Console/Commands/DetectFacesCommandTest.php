<?php

use App\Frame\Rendering\SamplePhotos;
use App\Photos\Faces\DetectedFaces;
use App\Photos\Faces\FaceDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeFaceDetector;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->detector = new FakeFaceDetector;

    $this->app->instance(FaceDetector::class, $this->detector);

    $this->samples = app(SamplePhotos::class)->all();
});

it('searches the photos without faces and prints a summary', function () {
    $this->artisan('detect-faces')
        ->expectsOutput("Searching faces in sample photo {$this->samples[0]}...")
        ->expectsOutput("  sample photo {$this->samples[0]}: 0 faces in 5 ms.")
        ->expectsOutputToContain('Searched '.count($this->samples).' photos, found 0 faces, 0 failed')
        ->assertSuccessful();

    $this->artisan('detect-faces')
        ->expectsOutput('Every photo already has its faces.')
        ->assertSuccessful();
});

it('searches every photo again with --all', function () {
    $this->artisan('detect-faces')->assertSuccessful();

    $this->artisan('detect-faces --all')
        ->expectsOutputToContain('Searched '.count($this->samples).' photos')
        ->assertSuccessful();
});

it('fails when a photo fails or the detector cannot run', function () {
    $this->detector->answers[$this->samples[0]] = new DetectedFaces(error: 'decode failed');

    $this->artisan('detect-faces')
        ->expectsOutput("  sample photo {$this->samples[0]}: failed: decode failed")
        ->assertFailed();

    $this->detector->unreachable = 'Connection refused';

    $this->artisan('detect-faces')
        ->expectsOutput('The face detector could not run: Connection refused')
        ->assertFailed();
});
