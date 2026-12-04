<?php

use App\Device\Enums\PrevResult;
use App\Device\Enums\WakeReason;
use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);

    $this->app->instance(Chrome::class, $this->chrome);

    $this->travelTo(brussels('2026-12-04 15:20:00'));
});

it('serves the frame of the slot with its length, ETag and sleep time', function () {
    $etag = storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')), "\x26");

    $response = $this->get(route('deviceFrames.show'))
        ->assertOk()
        ->assertHeader('Content-Length', '960000')
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertHeader('ETag', $etag)
        ->assertHeader('X-Sleep-Seconds', '2400')
        ->assertHeaderMissing('Transfer-Encoding')
        ->assertHeaderMissing('Content-Encoding')
        ->assertHeaderMissing('Set-Cookie');

    expect($response->getContent())->toBe(str_repeat("\x26", 960_000))
        ->and($etag)->toMatch('/^"[0-9a-f]{32}"$/')
        ->and($this->chrome->urls)->toBeEmpty();
});

it('answers 304 without a body when the device already shows the frame', function (string $format) {
    $etag = storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $response = $this->get(route('deviceFrames.show'), ['If-None-Match' => sprintf($format, trim($etag, '"'))])
        ->assertStatus(304)
        ->assertHeader('ETag', $etag)
        ->assertHeader('X-Sleep-Seconds', '2400');

    expect($response->getContent())->toBe('');
})->with([
    'as sent' => '"%s"',
    'without quotes' => '%s',
    'as a weak ETag' => 'W/"%s"',
]);

it('sends the new frame when the device shows another one', function () {
    $etag = storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), ['If-None-Match' => '"00000000000000000000000000000000"'])
        ->assertOk()
        ->assertHeader('ETag', $etag);
});

it('gives a device that wakes a few minutes early the frame of the coming slot', function () {
    $this->travelTo(brussels('2026-12-04 15:57:00'));

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));
    $etag = storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 16:00')), "\xFF");

    $this->get(route('deviceFrames.show'))
        ->assertOk()
        ->assertHeader('ETag', $etag)
        ->assertHeader('X-Sleep-Seconds', (string) (63 * 60));
});

it('sleeps until the first slot of the next day after the last slot', function () {
    $this->travelTo(brussels('2026-12-04 23:00:10'));

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 23:00')));

    $this->get(route('deviceFrames.show'))
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', (string) (8 * 3600 - 10));
});

it('renders the frame at once when the device arrives before it exists', function () {
    $response = $this->get(route('deviceFrames.show'))->assertOk();

    $frame = new RenderedFrame('device/2026-12-04/1500');

    expect(strlen($response->getContent()))->toBe(960_000)
        ->and($frame->has('frame.bin'))->toBeTrue()
        ->and($frame->has('ink-adapted.png'))->toBeTrue()
        ->and($frame->has('screen.png'))->toBeFalse()
        ->and($frame->details()['updated_at'])->toBe('2026-12-04T15:00:00+01:00')
        ->and(DeviceRequest::sole()->rendered_on_request)->toBeTrue();
});

it('answers 503 with one hour of sleep when no frame can be made', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    $response = $this->get(route('deviceFrames.show'))
        ->assertStatus(503)
        ->assertHeader('X-Sleep-Seconds', '3600')
        ->assertHeaderMissing('ETag');

    expect($response->getContent())->toBe('')
        ->and(DeviceRequest::sole())->status->toBe(503)->sleep_seconds->toBe(3600)->etag->toBeNull();
});

it('answers 503 rather than send a frame of the wrong length', function () {
    Storage::disk('frames')->put('device/2026-12-04/1500/frame.bin', str_repeat("\x00", 1000));

    $this->get(route('deviceFrames.show'))
        ->assertStatus(503)
        ->assertHeader('X-Sleep-Seconds', '3600');
});

it('renders a new frame with another photo on a button press', function () {
    $this->travelTo(brussels('2026-12-04 15:20:00'));

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'timer'])->assertOk();

    $this->travelTo(brussels('2026-12-04 15:31:12'));

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'button'])
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', (string) (28 * 60 + 48));

    $slotFrame = new RenderedFrame('device/2026-12-04/1500');
    $buttonFrame = new RenderedFrame('device/2026-12-04/153112-button');

    expect($buttonFrame->has('frame.bin'))->toBeTrue()
        ->and($buttonFrame->details()['updated_at'])->toBe('2026-12-04T15:31:12+01:00')
        ->and($buttonFrame->details()['photo'])->not->toBe($slotFrame->details()['photo'])
        ->and(DeviceRequest::latest('id')->first())
        ->slot_at->toBeNull()
        ->frame->toBe('device/2026-12-04/153112-button')
        ->rendered_on_request->toBeTrue();
});

it('skips the next slot after a button press less than 15 minutes before it', function () {
    $this->travelTo(brussels('2026-12-04 15:50:00'));

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'button'])
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', (string) (70 * 60));
});

it('renders on a button press at night too', function () {
    $this->travelTo(brussels('2026-12-05 02:10:00'));

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 23:00')));

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'button'])
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', (string) (4 * 3600 + 50 * 60));

    expect((new RenderedFrame('device/2026-12-05/021000-button'))->details()['updated_at'])->toBe('2026-12-05T02:10:00+01:00');
});

it('logs every request with its headers, the answer and the time since the previous request', function () {
    $etag = storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $headers = [
        'X-Device-Id' => 'a1b2c3d4e5f6',
        'X-Firmware' => '0.2.0',
        'X-Wake-Reason' => 'timer',
        'X-Battery-Mv' => '3912',
        'X-Rssi' => '-67',
        'X-Wifi-Ms' => '1250',
        'X-Reset-Reason' => 'deepsleep',
        'X-Prev-Awake-Ms' => '23500',
        'X-Prev-Result' => 'wifi_failed',
        'X-Failed-Wakes' => '2',
    ];

    $this->get(route('deviceFrames.show'), $headers)->assertOk();

    $this->travel(30)->minutes();

    $this->get(route('deviceFrames.show'), ['If-None-Match' => $etag, ...$headers])->assertStatus(304);

    [$first, $second] = DeviceRequest::orderBy('id')->get();

    expect($first)
        ->requested_at->toEqual(brussels('2026-12-04 15:20:00'))
        ->device_id->toBe('a1b2c3d4e5f6')
        ->firmware->toBe('0.2.0')
        ->wake_reason->toBe(WakeReason::Timer)
        ->battery_mv->toBe(3912)
        ->rssi->toBe(-67)
        ->wifi_ms->toBe(1250)
        ->reset_reason->toBe('deepsleep')
        ->prev_awake_ms->toBe(23500)
        ->prev_result->toBe(PrevResult::WifiFailed)
        ->failed_wakes->toBe(2)
        ->if_none_match->toBeNull()
        ->status->toBe(200)
        ->etag->toBe($etag)
        ->sleep_seconds->toBe(2400)
        ->slot_at->toEqual(brussels('2026-12-04 15:00'))
        ->frame->toBe('device/2026-12-04/1500')
        ->rendered_on_request->toBeFalse()
        ->previous_request_id->toBeNull()
        ->seconds_since_previous->toBeNull();

    expect($second)
        ->if_none_match->toBe($etag)
        ->status->toBe(304)
        ->etag->toBe($etag)
        ->sleep_seconds->toBe(600)
        ->previous_request_id->toBe($first->id)
        ->seconds_since_previous->toBe(30 * 60);
});

it('keeps the time since the previous request per device', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), ['X-Device-Id' => 'first'])->assertOk();

    $this->travel(5)->minutes();

    $this->get(route('deviceFrames.show'), ['X-Device-Id' => 'second'])->assertOk();

    $this->travel(5)->minutes();

    $this->get(route('deviceFrames.show'), ['X-Device-Id' => 'first'])->assertOk();

    expect(DeviceRequest::orderBy('id')->pluck('seconds_since_previous')->all())->toBe([null, null, 600]);
});

it('stores malformed and missing headers as null and still serves the frame', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), [
        'X-Device-Id' => str_repeat('x', 300),
        'X-Wake-Reason' => 'sneeze',
        'X-Battery-Mv' => '3.9V',
        'X-Rssi' => '12',
        'X-Wifi-Ms' => '99999999999999999999',
        'X-Reset-Reason' => "brown\tout",
        'X-Prev-Awake-Ms' => '-5',
        'X-Prev-Result' => 'great',
        'X-Failed-Wakes' => '',
    ])
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', '2400');

    expect(DeviceRequest::sole())
        ->device_id->toBeNull()
        ->firmware->toBeNull()
        ->wake_reason->toBeNull()
        ->battery_mv->toBeNull()
        ->rssi->toBeNull()
        ->wifi_ms->toBeNull()
        ->reset_reason->toBeNull()
        ->prev_awake_ms->toBeNull()
        ->prev_result->toBeNull()
        ->failed_wakes->toBeNull()
        ->status->toBe(200);
});

it('reads the wake reason and the previous result without minding case', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'Power', 'X-Prev-Result' => 'PAINT_FAILED'])->assertOk();

    expect(DeviceRequest::sole())
        ->wake_reason->toBe(WakeReason::Power)
        ->prev_result->toBe(PrevResult::PaintFailed);
});

it('decides the 24 hours of sleep from the battery voltage of the request', function (?string $millivolts, int $sleepSeconds) {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), array_filter(['X-Battery-Mv' => $millivolts]))
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', (string) $sleepSeconds);

    expect(DeviceRequest::sole()->sleep_seconds)->toBe($sleepSeconds);
})->with([
    'below the cutoff' => ['3299', 86400],
    'at the plausible minimum' => ['2500', 86400],
    'at the cutoff' => ['3300', 2400],
    'above the cutoff' => ['3950', 2400],
    'below the plausible minimum, a broken reading' => ['2499', 2400],
    'a reading of zero' => ['0', 2400],
    'missing' => [null, 2400],
    'malformed' => ['3.2V', 2400],
]);

it('follows the cutoff in the config', function () {
    config(['frame.battery.cutoff_mv' => 3500]);

    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), ['X-Battery-Mv' => '3450'])->assertHeader('X-Sleep-Seconds', '86400');
});

it('asks for 24 hours below the cutoff on a 304', function () {
    $etag = storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $this->get(route('deviceFrames.show'), ['X-Battery-Mv' => '3250', 'If-None-Match' => $etag])
        ->assertStatus(304)
        ->assertHeader('ETag', $etag)
        ->assertHeader('X-Sleep-Seconds', '86400');
});

it('asks for 24 hours below the cutoff on a 503, and one hour above it', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    $this->get(route('deviceFrames.show'), ['X-Battery-Mv' => '3250'])
        ->assertStatus(503)
        ->assertHeader('X-Sleep-Seconds', '86400');

    $this->get(route('deviceFrames.show'), ['X-Battery-Mv' => '3300'])
        ->assertStatus(503)
        ->assertHeader('X-Sleep-Seconds', '3600');
});

it('ignores the wake reason and the previous result for the 24 hours of sleep', function () {
    $this->travelTo(brussels('2026-12-04 15:40:00'));

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'button', 'X-Battery-Mv' => '3250'])
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', '86400');

    $this->get(route('deviceFrames.show'), ['X-Wake-Reason' => 'button', 'X-Battery-Mv' => '4100', 'X-Prev-Result' => 'low_battery'])
        ->assertOk()
        ->assertHeader('X-Sleep-Seconds', '1200');
});
