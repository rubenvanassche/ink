<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

it('serves a synced album photo and nothing outside the photos folder', function (string $path, int $status) {
    Storage::disk('photos')->put('0123456789abcdef/photo.jpg', File::get(resource_path('scenarios/photos/foto-23.jpg')));
    File::put(config('frame.data_path').'/config.yaml', 'timezone: Europe/Brussels');

    $this->get("/album-photos/{$path}")->assertStatus($status);
})->with([
    ['0123456789abcdef/photo.jpg', 200],
    ['0123456789abcdef/missing.jpg', 404],
    ['../config.yaml', 404],
    ['0123456789abcdef/../../config.yaml', 404],
]);
