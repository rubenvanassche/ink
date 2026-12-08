<?php

use App\Device\Enums\PrevResult;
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
    $this->auth = ['Authorization' => 'Bearer '.$this->device->issueToken()];

    $this->status = fn (array $body = []) => $this->postJson(route('tesserae.statuses.store', 'seeed_ee02_a1b2c3'), [
        'battery_mv' => 3950,
        'battery_pct' => 72,
        'rssi' => -61,
        'ip' => '192.168.1.50',
        'next_sleep_s' => 3600,
        'fw_version' => '1.71.0',
        'panel_w' => 1200,
        'panel_h' => 1600,
        'ota' => ['schema' => 1],
        'can_stay_awake' => true,
        'tz' => '',
        'logs' => ['schema' => 1, 'ring_bytes' => 3072],
        ...$body,
    ], $this->auth);
});

it('answers with the sleep time of the schedule, the clock fields and no update', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->assertOk();

    $this->travel(4)->seconds();

    ($this->status)()
        ->assertOk()
        ->assertExactJson([
            'status' => 200,
            'config' => ['button_wake_s' => 0],
            'next_poll_s' => 40 * 60 - 4,
            'server_time' => brussels('2026-12-04 15:20:04')->getTimestamp(),
            'local_time' => '2026-12-04T15:20:04+01:00',
            'tz' => 'Europe/Brussels',
            'tz_offset_seconds' => 3600,
            'dst_active' => false,
        ])
        ->assertJsonMissingPath('ota')
        ->assertJsonMissingPath('config.always_on')
        ->assertJsonMissingPath('wake_at')
        ->assertJsonMissingPath('logs')
        ->assertHeader('Date');
});

it('asks for 24 hours below the battery cutoff', function () {
    ($this->status)(['battery_mv' => 3250])->assertJsonPath('next_poll_s', 86_400);
});

it('asks the device to come back in a minute while its frame renders after a button press', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->travelTo(brussels('2026-12-04 15:50:00'));

    $this->get(route('tesserae.frames.show', ['deviceId' => 'seeed_ee02_a1b2c3', 'button' => 'refresh', 'button_event_id' => '1']), $this->auth)->assertNoContent();

    ($this->status)()->assertJsonPath('next_poll_s', 60);

    $this->travelTo(brussels('2026-12-04 15:51:20'));

    $this->get(route('tesserae.frames.show', 'seeed_ee02_a1b2c3'), $this->auth)->assertOk();

    ($this->status)()->assertJsonPath('next_poll_s', (69 * 60) - 20);
});

it('maps the reported fields to the columns of the device log and keeps the rest', function () {
    ($this->status)(['diag' => ['id' => 1234, 'paint_error' => 'refresh_timeout', 'reset' => 'brownout', 'at' => 1790000000]]);

    $row = DeviceRequest::sole();

    expect($row)
        ->protocol->toBe('tesserae')
        ->endpoint->toBe('status')
        ->device_id->toBe('seeed_ee02_a1b2c3')
        ->firmware->toBe('1.71.0')
        ->wake_reason->toBeNull()
        ->battery_mv->toBe(3950)
        ->rssi->toBe(-61)
        ->reset_reason->toBe('brownout')
        ->prev_result->toBe(PrevResult::PaintFailed)
        ->sleep_seconds->toBe(40 * 60)
        ->extra->toMatchArray(['battery_pct' => 72, 'ip' => '192.168.1.50', 'next_sleep_s' => 3600, 'ota' => ['schema' => 1]])
        ->and($row->extra)->not->toHaveKeys(['battery_mv', 'rssi', 'fw_version'])
        ->and($row->problems())->toBe(['Previous wake: paint_failed', 'Brownout reset']);
});

it('stores malformed fields as null and still answers', function () {
    ($this->status)(['battery_mv' => 'lots', 'rssi' => 12, 'fw_version' => str_repeat('x', 200)])->assertOk();

    expect(DeviceRequest::sole())->battery_mv->toBeNull()->rssi->toBeNull()->firmware->toBe('1.71.0');
});

it('answers 401 with an unknown token', function () {
    $this->postJson(route('tesserae.statuses.store', 'seeed_ee02_a1b2c3'), [], ['Authorization' => 'Bearer nonsense'])->assertUnauthorized();
});
