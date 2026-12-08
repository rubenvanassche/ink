<?php

use App\Frame\Rendering\Chrome;
use App\Frame\Rendering\RenderedFrame;
use App\Models\TesseraeDevice;
use App\Tesserae\Actions\ServeTesseraeFrameAction;
use App\Tesserae\Actions\TranslateFrameToTesseraeAction;
use App\Tesserae\Enums\FrameAnswer;
use App\Tesserae\TesseraeFrame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeFramesDisk();

    $this->chrome = new FakeChrome(photoHeight: 40);
    $this->app->instance(Chrome::class, $this->chrome);

    $this->device = TesseraeDevice::factory()->approved()->create();
});

function serveTesseraeFrame(TesseraeDevice $device, string $moment, ?string $ifNoneMatch = null, ?string $button = null, ?int $eventId = null): TesseraeFrame
{
    return app(ServeTesseraeFrameAction::class)->execute($device->refresh(), brussels($moment), $ifNoneMatch, $button, $eventId);
}

function renderIdOf(RenderedFrame $frame): string
{
    $bytes = Storage::disk('frames')->get("{$frame->directory}/frame.bin");

    return substr(hash('sha256', app(TranslateFrameToTesseraeAction::class)->execute($bytes)), 0, 16);
}

function runDeferredRenders(): void
{
    app(DeferredCallbackCollection::class)->invoke();
}

it('serves the frame of the slot with the digest of the translated frame as render id', function () {
    storeDeviceFrame($slot = RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')), "\xF0");

    $served = serveTesseraeFrame($this->device, '2026-12-04 15:20:00');

    expect($served)
        ->status->toBe(200)
        ->answer->toBe(FrameAnswer::SlotFrame)
        ->renderId->toBe(substr(hash('sha256', str_repeat("\x01", 960_000)), 0, 16))
        ->and($served->frame->directory)->toBe($slot->directory)
        ->and($served->etag())->toBe("\"{$served->renderId}\"")
        ->and($this->device->refresh())
        ->frame_answer->toBe(FrameAnswer::SlotFrame)
        ->frame_answered_at->toEqual(brussels('2026-12-04 15:20:00'));
});

it('answers 304 when the device already shows the frame', function (string $format) {
    $frame = RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00'));
    storeDeviceFrame($frame);

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:20:00', sprintf($format, renderIdOf($frame)))->status)->toBe(304)
        ->and(serveTesseraeFrame($this->device, '2026-12-04 15:20:00', '"0000000000000000"')->status)->toBe(200);
})->with([
    'as the firmware sends it' => '"%s"',
    'without quotes' => '%s',
    'as a weak ETag' => 'W/"%s"',
]);

it('gives a device that wakes a few minutes early the frame of the coming slot', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 16:00')), "\xFF");

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:57:00')->frame->directory)->toBe('device/2026-12-04/1600');
});

it('answers 204 for a frame that does not exist yet and renders it after the answer', function () {
    $served = serveTesseraeFrame($this->device, '2026-12-04 15:20:00');

    $frame = new RenderedFrame('device/2026-12-04/1500');

    expect($served)
        ->status->toBe(204)
        ->answer->toBe(FrameAnswer::Rendering)
        ->renderedOnRequest->toBeTrue()
        ->renderId->toBeNull()
        ->and($frame->has('frame.bin'))->toBeFalse();

    runDeferredRenders();

    expect($frame->has('frame.bin'))->toBeTrue()
        ->and($frame->details()['updated_at'])->toBe('2026-12-04T15:00:00+01:00')
        ->and(serveTesseraeFrame($this->device, '2026-12-04 15:21:00')->status)->toBe(200);
});

it('answers 503 after a failed render instead of rendering every minute', function () {
    $this->app->instance(Chrome::class, new class extends Chrome
    {
        public function screenshot(string $path, string $pathAndQuery, int $width, int $height, bool $transparent = false, bool $fullPage = false): void
        {
            throw new RuntimeException('Chrome is gone.');
        }
    });

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:20:00')->status)->toBe(204);

    runDeferredRenders();

    expect($this->device->refresh()->failed_frame)->toBe('device/2026-12-04/1500')
        ->and(serveTesseraeFrame($this->device, '2026-12-04 15:21:00'))
        ->status->toBe(503)
        ->answer->toBe(FrameAnswer::Failed);
});

it('answers 503 rather than send a stored frame of the wrong length', function () {
    Storage::disk('frames')->put('device/2026-12-04/1500/frame.bin', str_repeat("\x00", 1000));

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:20:00')->status)->toBe(503);
});

it('renders a new frame with another photo for a button press and serves it to the next wake', function () {
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels('2026-12-04 15:00')));
    $this->chrome->urls = [];

    $press = serveTesseraeFrame($this->device, '2026-12-04 15:31:12', button: 'refresh', eventId: 42);

    expect($press)
        ->status->toBe(204)
        ->answer->toBe(FrameAnswer::Rendering)
        ->slot->toBeNull()
        ->and($press->frame->directory)->toBe('device/2026-12-04/153112-button');

    runDeferredRenders();

    $collect = serveTesseraeFrame($this->device, '2026-12-04 15:32:15', '"0000000000000000"');

    expect($collect)
        ->status->toBe(200)
        ->answer->toBe(FrameAnswer::ButtonFrame)
        ->and($collect->frame->directory)->toBe('device/2026-12-04/153112-button')
        ->and($collect->frame->details()['updated_at'])->toBe('2026-12-04T15:31:12+01:00')
        ->and($collect->frame->details()['photo'])->not->toBe((new RenderedFrame('device/2026-12-04/1500'))->details()['photo'] ?? null);
});

it('treats a retry with the same button event id as the same press', function () {
    serveTesseraeFrame($this->device, '2026-12-04 15:31:12', button: 'refresh', eventId: 42);
    runDeferredRenders();

    $retry = serveTesseraeFrame($this->device, '2026-12-04 15:31:20', button: 'refresh', eventId: 42);

    expect($retry->status)->toBe(200)
        ->and($retry->frame->directory)->toBe('device/2026-12-04/153112-button');

    expect(serveTesseraeFrame($this->device, '2026-12-04 15:40:00', button: 'refresh', eventId: 43)->frame->directory)->toBe('device/2026-12-04/154000-button')
        ->and(serveTesseraeFrame($this->device, '2026-12-04 15:41:00', button: 'refresh', eventId: 0)->frame->directory)->toBe('device/2026-12-04/154100-button');
});

it('goes back to the slot frames at the wake the button press asked for', function (string $press, string $stillButton, string $backToSlots, string $slot) {
    serveTesseraeFrame($this->device, $press, button: 'refresh', eventId: 1);
    runDeferredRenders();
    storeDeviceFrame(RenderedFrame::forDeviceSlot(brussels($slot)));

    expect(serveTesseraeFrame($this->device, $stillButton)->answer)->toBe(FrameAnswer::ButtonFrame)
        ->and(serveTesseraeFrame($this->device, $backToSlots))
        ->answer->toBe(FrameAnswer::SlotFrame)
        ->frame->directory->toBe(RenderedFrame::forDeviceSlot(brussels($slot))->directory);
})->with([
    'press at 15:31, next slot 16:00' => ['2026-12-04 15:31:12', '2026-12-04 15:54:00', '2026-12-04 15:56:00', '2026-12-04 16:00'],
    'press at 15:50, 16:00 is skipped' => ['2026-12-04 15:50:00', '2026-12-04 16:30:00', '2026-12-04 16:56:00', '2026-12-04 17:00'],
]);
