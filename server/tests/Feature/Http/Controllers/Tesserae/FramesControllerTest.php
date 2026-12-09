<?php

use App\Frame\Rendering\RenderedFrame;
use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->travelTo(brussels('2026-12-04 15:20:00'));

    $this->device = TesseraeDevice::factory()->create();
    $this->token = $this->device->issueToken();
});

it('answers 401 without a known token and 403 with the token of another device', function (?string $token, string $deviceId, int $status) {
    TesseraeDevice::factory()->create(['device_id' => 'other_frame', 'mac' => 'aa:bb:cc:00:00:01']);

    $this->getJson(route('tesserae.frames.show', $deviceId), $token === null ? [] : ['Authorization' => 'Bearer '.($token === 'valid' ? $this->token : $token)])
        ->assertStatus($status);

    expect(DeviceRequest::sole())->endpoint->toBe('frame')->status->toBe($status);
})->with([
    'no token' => [null, 'seeed_ee02_a1b2c3', 401],
    'unknown token' => ['nonsense', 'seeed_ee02_a1b2c3', 401],
    'token of another device' => ['valid', 'other_frame', 403],
]);

it('describes the frame in JSON with its ETag and download address, also with the token in X-Tesserae-Token', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')), "\xF0");

    $renderId = substr(hash('sha256', str_repeat("\x01", 960_000)), 0, 16);
    $url = route('tesserae.renders.show', ['deviceId' => 'seeed_ee02_a1b2c3', 'renderId' => $renderId, 'frame' => 'device/2026-12-04/1500']);

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), ['X-Tesserae-Token' => $this->token])
        ->assertOk()
        ->assertExactJson([
            'url' => $url,
            'format' => 'bin',
            'panel_w' => 1200,
            'panel_h' => 1600,
            'render_id' => $renderId,
            'renderer_id' => 'familieframe__seeed_ee02_a1b2c3',
            'button_wake_s' => 0,
        ])
        ->assertHeader('ETag', "\"{$renderId}\"")
        ->assertHeader('Content-Location', $url)
        ->assertHeader('Date');

    expect(DeviceRequest::sole())
        ->endpoint->toBe('frame')
        ->device_id->toBe('seeed_ee02_a1b2c3')
        ->status->toBe(200)
        ->frame->toBe('device/2026-12-04/1500');
});

it('answers 304 without a body when the device shows the frame', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $auth = ['Authorization' => "Bearer {$this->token}"];
    $etag = $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $auth)->headers->get('ETag');

    $response = $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), [...$auth, 'If-None-Match' => $etag])->assertStatus(304);

    expect($response->getContent())->toBe('');
});
