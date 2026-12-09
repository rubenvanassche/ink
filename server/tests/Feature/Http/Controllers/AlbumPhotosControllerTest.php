<?php

use App\DataDisk\DataDisk;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $folder = DataDisk::fromConfig()->photosPath().'/0123456789abcdef';

    File::ensureDirectoryExists($folder);
    File::copy(resource_path('scenarios/photos/foto-23.jpg'), "{$folder}/photo.jpg");
    File::put(config('frame.data_path').'/config.yaml', 'timezone: Europe/Brussels');
});

it('serves a synced album photo', function () {
    $this->get(route('albumPhotos.show', ['path' => '0123456789abcdef/photo.jpg']))
        ->assertOk()
        ->assertHeader('content-type', 'image/jpeg');
});

it('does not serve files outside the photos folder', function (string $path) {
    $this->get("/album-photos/{$path}")->assertNotFound();
})->with([
    '../config.yaml',
    '../../../.env',
    '0123456789abcdef/missing.jpg',
]);
