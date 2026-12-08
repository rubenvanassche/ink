<?php

use App\Frame\Rendering\RenderedFrame;
use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    TesseraeDevice::factory()->approved()->create();

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')), "\xF6");

    $this->renderId = substr(hash('sha256', str_repeat("\x03", 960_000)), 0, 16);
});

it('downloads the frame in the palette codes of the Tesserae firmware without a token', function () {
    $response = $this->get(route('tesserae.renders.show', ['deviceId' => 'seeed_ee02_a1b2c3', 'renderId' => $this->renderId, 'frame' => 'device/2026-12-04/1500']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertHeader('Content-Length', '960000')
        ->assertHeader('ETag', "\"{$this->renderId}\"")
        ->assertHeader('Date')
        ->assertHeaderMissing('Transfer-Encoding')
        ->assertHeaderMissing('Content-Encoding');

    expect($response->getContent())->toBe(str_repeat("\x03", 960_000));
});

it('answers 404 for a frame that does not match the render id, a path outside the device frames or an unknown device', function (array $parameters) {
    $this->get(route('tesserae.renders.show', [
        'deviceId' => 'seeed_ee02_a1b2c3',
        'renderId' => $this->renderId,
        'frame' => 'device/2026-12-04/1500',
        ...$parameters,
    ]))->assertNotFound();
})->with([
    'other render id' => [['renderId' => '0123456789abcdef']],
    'other frame' => [['frame' => 'device/2026-12-04/1600']],
    'outside the device frames' => [['frame' => '../database.sqlite']],
    'unknown device' => [['deviceId' => 'someone_else']],
]);
