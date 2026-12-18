<?php

it('serves a scenario photo', function () {
    $this->get(route('scenarioPhotos.show', ['path' => 'foto-23.jpg']))
        ->assertOk()
        ->assertHeader('content-type', 'image/jpeg');
});

it('does not serve files outside the photo folder', function (string $path) {
    $this->get("/scenario-photos/{$path}")->assertNotFound();
})->with([
    '../2027-02-07_1000_gewone-dag.json',
    '../../../.env',
    'missing.jpg',
]);
