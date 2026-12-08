<?php

use App\Device\Enums\WakeReason;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->app->instance(Chrome::class, new FakeChrome(photoHeight: 40));

    $this->travelTo(brussels('2026-12-04 15:20:00'));

    $this->device = TesseraeDevice::factory()->approved()->create();
    $this->token = $this->device->issueToken();
    $this->auth = ['Authorization' => "Bearer {$this->token}"];
});

it('answers 401 without a token or with an unknown one, and 403 with the token of another device', function (array $headers, string $deviceId, int $status) {
    TesseraeDevice::factory()->approved()->create(['device_id' => 'other_frame', 'mac' => 'aa:bb:cc:00:00:01']);

    $this->getJson(route('tesserae.frames.show', $deviceId), $headers === [] ? [] : ['Authorization' => 'Bearer '.($headers['token'] === 'valid' ? $this->token : 'nonsense')])
        ->assertStatus($status)
        ->assertJsonPath('status', $status);

    expect(DeviceRequest::sole())
        ->endpoint->toBe('frame')
        ->device_id->toBe($deviceId)
        ->status->toBe($status)
        ->and($this->device->refresh()->token_used_at)->toBeNull();
})->with([
    'no token' => [[], 'seeed_ee02_a1b2c3', 401],
    'unknown token' => [['token' => 'unknown'], 'seeed_ee02_a1b2c3', 401],
    'token of another device' => [['token' => 'valid'], 'other_frame', 403],
]);

it('accepts the token in X-Tesserae-Token too', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), ['X-Tesserae-Token' => $this->token])->assertOk();
});

it('describes the frame in JSON with its ETag, download address and Date header, and marks the token as used', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')), "\xF0");

    $renderId = substr(hash('sha256', str_repeat("\x01", 960_000)), 0, 16);
    $url = route('tesserae.renders.show', ['deviceId' => 'seeed_ee02_a1b2c3', 'renderId' => $renderId, 'frame' => 'device/2026-12-04/1500']);

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)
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
        ->assertHeader('Cache-Control', 'no-cache, private')
        ->assertHeader('Date');

    expect(strlen($url))->toBeLessThan(256)
        ->and($this->device->refresh()->token_used_at)->not->toBeNull();

    expect(DeviceRequest::sole())
        ->protocol->toBe('tesserae')
        ->endpoint->toBe('frame')
        ->device_id->toBe('seeed_ee02_a1b2c3')
        ->firmware->toBe('1.71.0')
        ->wake_reason->toBe(WakeReason::Timer)
        ->status->toBe(200)
        ->etag->toBe("\"{$renderId}\"")
        ->sleep_seconds->toBeNull()
        ->slot_at->toEqual(brussels('2026-12-04 15:00'))
        ->frame->toBe('device/2026-12-04/1500')
        ->rendered_on_request->toBeFalse();
});

it('answers 304 with the ETag and the address but no body when the device shows the frame', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $etag = $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->headers->get('ETag');

    $response = $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), [...$this->auth, 'If-None-Match' => $etag])
        ->assertStatus(304)
        ->assertHeader('ETag', $etag)
        ->assertHeader('Content-Location');

    expect($response->getContent())->toBe('');
});

it('answers 204 at once and renders the frame after the answer', function () {
    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)
        ->assertNoContent()
        ->assertHeaderMissing('ETag');

    expect((new RenderedFrame('device/2026-12-04/1500'))->has('frame.bin'))->toBeTrue()
        ->and(DeviceRequest::sole())->status->toBe(204)->rendered_on_request->toBeTrue()->extra->toMatchArray(['answer' => 'rendering']);

    $this->travel(70)->seconds();

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->assertOk();
});

it('answers 503 when the render after the answer failed', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->assertNoContent();

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->assertStatus(503);

    expect(DeviceRequest::latest('id')->first()->problems())->toBe(['Server answered 503']);
});

it('reads a button press from the query, logs it as a button wake and serves its frame on the next wake', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->travelTo(brussels('2026-12-04 15:31:12'));

    $this->get(route('tesserae.frames.show', ['deviceId' => 'seeed_ee02_a1b2c3', 'button' => 'refresh', 'button_event_id' => '42']), $this->auth)->assertNoContent();

    expect(DeviceRequest::sole())
        ->wake_reason->toBe(WakeReason::Button)
        ->slot_at->toBeNull()
        ->frame->toBe('device/2026-12-04/153112-button')
        ->extra->toMatchArray(['button' => 'refresh', 'button_event_id' => 42]);

    $this->travel(65)->seconds();

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->assertOk()->assertJsonPath('url', fn (string $url) => str_contains($url, '153112-button'));
});

it('accepts the old query name `event` for the button event id', function () {
    $this->get(route('tesserae.frames.show', ['deviceId' => 'seeed_ee02_a1b2c3', 'button' => 'left', 'event' => '7']), $this->auth);

    expect($this->device->refresh()->last_button_event_id)->toBe(7);
});
