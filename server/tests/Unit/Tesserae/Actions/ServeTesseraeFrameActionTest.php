<?php

use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Models\DeviceRequest;
use App\Models\TesseraeDevice;
use App\Tesserae\Actions\ServeTesseraeFrameAction;
use App\Tesserae\Enums\FrameAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);
    $this->app->instance(Chrome::class, $this->chrome);

    $this->device = TesseraeDevice::factory()->create();
});

/** @param array<string, string> $query */
function serveTesseraeFrame(TesseraeDevice $device, string $moment, array $query = [], ?string $ifNoneMatch = null): Response
{
    $request = Request::create('/', 'GET', $query, server: $ifNoneMatch === null ? [] : ['HTTP_IF_NONE_MATCH' => $ifNoneMatch]);

    return app(ServeTesseraeFrameAction::class)->execute($device->refresh(), $request, brussels($moment));
}

function servedFrame(): string
{
    return DeviceRequest::query()->latest('id')->value('frame');
}

function runDeferredRenders(): void
{
    app(DeferredCallbackCollection::class)->invoke();
}

it('serves the frame of the slot in the palette codes of the firmware, with their digest as ETag', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')), "\xF0");

    $response = serveTesseraeFrame($this->device, '2026-12-04 15:20:00');

    $renderId = substr(hash('sha256', str_repeat("\x01", 960_000)), 0, 16);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('ETag'))->toBe("\"{$renderId}\"")
        ->and(servedFrame())->toBe('device/2026-12-04/1500')
        ->and($this->device->refresh())
        ->frame_answer->toBe(FrameAnswer::SlotFrame)
        ->frame_answered_at->toEqual(brussels('2026-12-04 15:20:00'));
});

it('answers 304 when the device already shows the frame', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    $etag = serveTesseraeFrame($this->device, '2026-12-04 15:20:00')->headers->get('ETag');

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:20:00', ifNoneMatch: $etag)->getStatusCode())->toBe(304)
        ->and(serveTesseraeFrame($this->device, '2026-12-04 15:20:00', ifNoneMatch: '"0000000000000000"')->getStatusCode())->toBe(200);
});

it('gives a device that wakes a few minutes early the frame of the coming slot', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 16:00')), "\xFF");

    serveTesseraeFrame($this->device, '2026-12-04 15:57:00');

    expect(servedFrame())->toBe('device/2026-12-04/1600');
});

it('answers 204 for a frame that does not exist yet and renders it after the answer', function () {
    expect(serveTesseraeFrame($this->device, '2026-12-04 15:20:00')->getStatusCode())->toBe(204)
        ->and($this->device->refresh()->frame_answer)->toBe(FrameAnswer::Rendering);

    runDeferredRenders();

    expect((new RenderedFrame('device/2026-12-04/1500'))->snapshot()->updatedAt->toIso8601String())->toBe('2026-12-04T15:00:00+01:00')
        ->and(serveTesseraeFrame($this->device, '2026-12-04 15:21:00')->getStatusCode())->toBe(200);
});

it('answers 503 after a failed render instead of rendering every minute', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    serveTesseraeFrame($this->device, '2026-12-04 15:20:00');
    runDeferredRenders();

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:21:00')->getStatusCode())->toBe(503)
        ->and($this->device->refresh()->frame_answer)->toBe(FrameAnswer::Failed);
});

it('answers 503 rather than send a stored frame of the wrong length', function () {
    Storage::disk('frames')->put('device/2026-12-04/1500/frame.bin', str_repeat("\x00", 1000));

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:20:00')->getStatusCode())->toBe(503);
});

it('renders a new frame with another photo for a button press and serves it to the next wake', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:31:12', ['button' => 'refresh', 'button_event_id' => '42'])->getStatusCode())->toBe(204)
        ->and(servedFrame())->toBe('device/2026-12-04/153112-button');

    runDeferredRenders();

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:32:15')->getStatusCode())->toBe(200)
        ->and($this->device->refresh()->frame_answer)->toBe(FrameAnswer::ButtonFrame)
        ->and((new RenderedFrame('device/2026-12-04/153112-button'))->snapshot()->photo)->not->toBe((new RenderedFrame('device/2026-12-04/1500'))?->snapshot()?->photo);
});

it('treats a retry with the same button event id as the same press', function () {
    serveTesseraeFrame($this->device, '2026-12-04 15:31:12', ['button' => 'refresh', 'button_event_id' => '42']);
    runDeferredRenders();

    serveTesseraeFrame($this->device, '2026-12-04 15:31:20', ['button' => 'refresh', 'button_event_id' => '42']);
    expect(servedFrame())->toBe('device/2026-12-04/153112-button');

    serveTesseraeFrame($this->device, '2026-12-04 15:40:00', ['button' => 'refresh', 'event' => '43']);
    expect(servedFrame())->toBe('device/2026-12-04/154000-button');

    serveTesseraeFrame($this->device, '2026-12-04 15:41:00', ['button' => 'refresh', 'button_event_id' => '0']);
    expect(servedFrame())->toBe('device/2026-12-04/154100-button');
});

it('goes back to the slot frames at the wake the button press asked for', function (string $press, string $stillButton, string $backToSlots, string $slot) {
    serveTesseraeFrame($this->device, $press, ['button' => 'refresh', 'button_event_id' => '1']);
    runDeferredRenders();
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels($slot)));

    serveTesseraeFrame($this->device, $stillButton);
    expect($this->device->refresh()->frame_answer)->toBe(FrameAnswer::ButtonFrame);

    serveTesseraeFrame($this->device, $backToSlots);
    expect(servedFrame())->toBe(RenderedFrame::forDeviceSlot(brussels($slot))->directory);
})->with([
    'press at 15:31, next slot 16:00' => ['2026-12-04 15:31:12', '2026-12-04 15:54:00', '2026-12-04 15:56:00', '2026-12-04 16:00'],
    'press at 15:50, 16:00 is skipped' => ['2026-12-04 15:50:00', '2026-12-04 16:30:00', '2026-12-04 16:56:00', '2026-12-04 17:00'],
]);
