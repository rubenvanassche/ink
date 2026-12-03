<?php

it('serves a design image', function (string $name) {
    $this->get(route('preview.design.show', $name))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
})->with(['2027-02-07_1000_gewone-dag', 'catalogue']);

it('does not serve other files', function (string $name) {
    $this->get(route('preview.design.show', $name))->assertNotFound();
})->with(['does-not-exist', '..%2F..%2Fserver%2F.env']);
