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
    $this->auth = ['Authorization' => 'Bearer '.$this->device->issueToken()];

    $this->status = fn (array $body = []) => $this->postJson(route('tesserae.statuses.store', 'seeed_ee02_a1b2c3'), [
        'battery_mv' => 3950,
        'battery_pct' => 72,
        'rssi' => -61,
        'next_sleep_s' => 3600,
        'fw_version' => '1.71.0',
        'ota' => ['schema' => 1],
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
        ]);

    expect(DeviceRequest::query()->latest('id')->first())
        ->endpoint->toBe('status')
        ->firmware->toBe('1.71.0')
        ->battery_mv->toBe(3950)
        ->rssi->toBe(-61)
        ->sleep_seconds->toBe(40 * 60 - 4);
});

it('stores malformed fields as null and still answers', function () {
    ($this->status)(['battery_mv' => 'lots', 'rssi' => 12])->assertOk();

    expect(DeviceRequest::sole())->battery_mv->toBeNull()->rssi->toBeNull();
});
