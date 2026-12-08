<?php

it('answers the probe of the Bluetooth setup with the names the firmware checks and a Date header', function () {
    $this->getJson(route('tesserae.capabilities.show'))
        ->assertOk()
        ->assertJsonPath('product', 'tesserae')
        ->assertJsonPath('api.name', 'companion')
        ->assertJsonPath('api.version', 1)
        ->assertHeader('Date');
});

it('serves the probe at the path of their protocol', function () {
    expect(route('tesserae.capabilities.show', absolute: false))->toBe('/api/app/v1');
});
