<?php

use App\Device\Enums\PrevResult;
use App\Device\Enums\WakeReason;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the requests newest first in local time, with a link to the frame served', function () {
    $older = DeviceRequest::factory()->create([
        'requested_at' => brussels('2026-12-04 14:00:05')->utc(),
        'frame' => 'device/2026-12-04/1400',
        'slot_at' => brussels('2026-12-04 14:00')->utc(),
        'sleep_seconds' => 3595,
    ]);

    DeviceRequest::factory()->create([
        'requested_at' => brussels('2026-12-04 15:00:17')->utc(),
        'frame' => 'device/2026-12-04/1500',
        'slot_at' => brussels('2026-12-04 15:00')->utc(),
        'battery_mv' => 3871,
        'previous_request_id' => $older->id,
        'seconds_since_previous' => 3612,
    ]);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertSee('Device log')
        ->assertSeeInOrder(['Fri 4 Dec 15:00:17', 'Fri 4 Dec 14:00:05'])
        ->assertSee('device/2026-12-04/1500/ink-adapted.png', false)
        ->assertSee('3871 mV')
        ->assertSee('1:00:12')
        ->assertSee('+17 s');
});

it('marks failures', function (array $attributes, string $problem) {
    DeviceRequest::factory()->create($attributes);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertSee('<tr class="failure">', false)
        ->assertSee($problem);
})->with([
    'a failed previous wake' => [['prev_result' => PrevResult::WifiFailed], 'Previous wake: wifi_failed'],
    'a brownout' => [['reset_reason' => 'brownout'], 'Brownout reset'],
    'failed wakes' => [['failed_wakes' => 3], '3 failed wakes'],
    'no frame' => [['status' => 503, 'etag' => null, 'frame' => null, 'slot_at' => null], 'Server answered 503'],
]);

it('marks a previous wake below the battery cutoff and explains 24 hours of sleep by the voltage', function () {
    DeviceRequest::factory()->create(['prev_result' => PrevResult::LowBattery, 'failed_wakes' => 0, 'battery_mv' => 3250, 'sleep_seconds' => 86400]);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertSee('<tr class="failure">', false)
        ->assertSee('Battery below the cutoff, the panel was not painted')
        ->assertSee('24:00:00')
        ->assertSee('(24 hours, battery at 3250 mV)')
        ->assertDontSee('Previous wake: low_battery');
});

it('counts only wifi, http and paint failures as failed wakes, like the firmware', function () {
    expect(collect(PrevResult::cases())->filter->isFailedWake()->values()->all())
        ->toBe([PrevResult::WifiFailed, PrevResult::HttpFailed, PrevResult::PaintFailed]);
});

it('does not mark a good request', function (PrevResult $result) {
    DeviceRequest::factory()->create(['prev_result' => $result]);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertDontSee('<tr class="failure">', false);
})->with([PrevResult::Ok, PrevResult::Unchanged]);

it('shows a request with only null headers', function () {
    DeviceRequest::factory()->create([
        'device_id' => null,
        'firmware' => null,
        'wake_reason' => null,
        'battery_mv' => null,
        'rssi' => null,
        'wifi_ms' => null,
        'reset_reason' => null,
        'prev_awake_ms' => null,
        'prev_result' => null,
        'failed_wakes' => null,
    ]);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertDontSee('<tr class="failure">', false);
});

it('marks a button press and leaves out the drift of a sleep that was cut short', function () {
    $older = DeviceRequest::factory()->create(['sleep_seconds' => 3600]);

    DeviceRequest::factory()->create([
        'wake_reason' => WakeReason::Button,
        'slot_at' => null,
        'frame' => 'device/2026-12-04/151234-button',
        'rendered_on_request' => true,
        'previous_request_id' => $older->id,
        'seconds_since_previous' => 600,
    ]);

    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertSee('Button press')
        ->assertSee('(rendered on request)')
        ->assertDontSee('-3000 s');
});

it('says so when there are no requests', function () {
    $this->get(route('preview.deviceRequests.index'))
        ->assertOk()
        ->assertSee('No requests yet.');
});

it('is in the preview navigation', function () {
    $this->get(route('preview.deviceRequests.index'))
        ->assertSee('<a href="'.route('preview.deviceRequests.index').'">Device log</a>', false);
});
