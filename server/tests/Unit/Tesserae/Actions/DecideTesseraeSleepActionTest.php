<?php

use App\Models\TesseraeDevice;
use App\Tesserae\Actions\DecideTesseraeSleepAction;
use App\Tesserae\Enums\FrameAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tesseraeDeviceAnswered(?FrameAnswer $answer, string $at = '2026-12-04 15:20:00'): TesseraeDevice
{
    return TesseraeDevice::factory()->approved()->create([
        'frame_answer' => $answer,
        'frame_answered_at' => $answer === null ? null : brussels($at)->utc(),
    ]);
}

it('follows the slot schedule after a slot frame', function () {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::SlotFrame), brussels('2026-12-04 15:20:05'), 3950))->toBe(40 * 60 - 5);
});

it('gives a device that wakes a few minutes early the slot after the coming one', function () {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::SlotFrame, '2026-12-04 15:57:00'), brussels('2026-12-04 15:57:00'), 3950))->toBe(63 * 60);
});

it('sleeps until the first slot of the next day after the last slot', function () {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::SlotFrame, '2026-12-04 23:00:10'), brussels('2026-12-04 23:00:10'), 3950))->toBe(8 * 3600 - 10);
});

it('asks the device to come back in a minute while its frame renders', function () {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::Rendering), brussels('2026-12-04 15:20:04'), 3950))->toBe(60);
});

it('sleeps one hour after a failed render, as after a 503 of our own contract', function () {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::Failed), brussels('2026-12-04 15:20:04'), 3950))->toBe(3600);
});

it('sleeps until the next slot after a button press frame, skipping a slot less than 15 minutes away', function (string $moment, int $seconds) {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::ButtonFrame, $moment), brussels($moment), 3950))->toBe($seconds);
})->with([
    'at 15:31:12' => ['2026-12-04 15:31:12', 28 * 60 + 48],
    'at 15:50:00, 16:00 is skipped' => ['2026-12-04 15:50:00', 70 * 60],
    'at night' => ['2026-12-05 02:10:00', 4 * 3600 + 50 * 60],
]);

it('sleeps 24 hours below the battery cutoff, whatever the frame answer', function (?FrameAnswer $answer) {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered($answer), brussels('2026-12-04 15:20:04'), 3250))->toBe(86_400);
})->with([
    'slot frame' => FrameAnswer::SlotFrame,
    'button frame' => FrameAnswer::ButtonFrame,
    'rendering' => FrameAnswer::Rendering,
    'failed' => FrameAnswer::Failed,
    'no frame request' => null,
]);

it('ignores a battery reading under the plausible minimum and a missing one', function (?int $millivolts) {
    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::SlotFrame), brussels('2026-12-04 15:20:05'), $millivolts))->toBe(40 * 60 - 5);
})->with([
    'broken reading' => 1200,
    'no battery' => null,
    'at the cutoff' => 3300,
]);

it('follows the cutoff in the config', function () {
    config(['frame.battery.cutoff_mv' => 3600]);

    expect(app(DecideTesseraeSleepAction::class)->execute(tesseraeDeviceAnswered(FrameAnswer::SlotFrame), brussels('2026-12-04 15:20:05'), 3550))->toBe(86_400);
});

it('ignores the frame answer of an earlier wake', function () {
    $device = tesseraeDeviceAnswered(FrameAnswer::Rendering, '2026-12-04 15:10:00');

    expect(app(DecideTesseraeSleepAction::class)->execute($device, brussels('2026-12-04 15:20:00'), 3950))->toBe(40 * 60);

    $device->update(['frame_answer' => null, 'frame_answered_at' => null]);

    expect(app(DecideTesseraeSleepAction::class)->execute($device, brussels('2026-12-04 15:20:00'), 3950))->toBe(40 * 60);
});
