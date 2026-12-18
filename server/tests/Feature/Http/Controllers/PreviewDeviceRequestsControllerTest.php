<?php

use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the requests newest first in local time, with what the device reported', function () {
    DeviceRequest::factory()->create([
        'requested_at' => brussels('2026-12-04 14:00:05')->utc(),
        'endpoint' => 'frame',
        'frame' => 'device/2026-12-04/1400',
    ]);

    DeviceRequest::factory()->create([
        'requested_at' => brussels('2026-12-04 15:00:17')->utc(),
        'battery_mv' => 3871,
        'rssi' => -67,
        'sleep_seconds' => 86_400,
    ]);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertSeeInOrder(['Fri 4 Dec 15:00:17', 'Fri 4 Dec 14:00:05'])
        ->assertSee('device/2026-12-04/1400/ink-adapted.png', false)
        ->assertSee('3871 mV')
        ->assertSee('-67 dBm')
        ->assertSee('24:00:00');
});

it('says so when there are no requests', function () {
    $this->get(route('preview.deviceRequests.index'))->assertOk()->assertSee('No requests yet.');
});
