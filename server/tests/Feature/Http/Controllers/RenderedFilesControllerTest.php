<?php

use Illuminate\Support\Facades\Storage;

it('serves a stored render', function () {
    Storage::fake('frames');
    Storage::disk('frames')->put('2027-02-07_1000_gewone-dag/default/ink.png', 'png');

    $this->get(route('preview.files.show', ['path' => '2027-02-07_1000_gewone-dag/default/ink.png']))->assertOk();
});

it('does not serve files outside the frames folder', function (string $path) {
    Storage::fake('frames');

    $this->get(route('preview.files.show', ['path' => $path]))->assertNotFound();
})->with(['../../.env', 'missing.png']);
