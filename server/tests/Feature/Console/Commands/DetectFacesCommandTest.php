<?php

use App\Photos\Faces\ChromeFaceDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('searches the album photos without faces and fails when one fails', function () {
    configureAlbums('0AbCdEfGhIjKlMnOpQrStUvWx');

    [$photo] = storeAlbumPhotos('0AbCdEfGhIjKlMnOpQrStUvWx', 2);

    app(ChromeFaceDetector::class)->answers[$photo->framePhoto()->name] = null;

    $this->artisan('detect-faces')
        ->expectsOutput('Searching faces in 2 photos...')
        ->expectsOutput('Searched 2 photos, 1 failed.')
        ->assertFailed();

    $this->artisan('detect-faces --all')
        ->expectsOutput('Searched 2 photos, 1 failed.')
        ->assertFailed();
});
