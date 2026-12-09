<?php

use App\Models\TesseraeDevice;
use App\Tesserae\Actions\DecideTesseraeSleepAction;
use App\Tesserae\Enums\FrameAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function sleepAfter(?FrameAnswer $answer, string $answeredAt, string $moment): int
{
    $device = TesseraeDevice::factory()->create([
        'frame_answer' => $answer,
        'frame_answered_at' => $answer === null ? null : brussels($answeredAt)->utc(),
    ]);

    return app(DecideTesseraeSleepAction::class)->execute($device, brussels($moment));
}

it('decides the sleep from the frame answer of the same wake', function (?FrameAnswer $answer, string $answeredAt, string $moment, int $seconds) {
    expect(sleepAfter($answer, $answeredAt, $moment))->toBe($seconds);
})->with([
    'slot frame' => [FrameAnswer::SlotFrame, '2026-12-04 15:20:00', '2026-12-04 15:20:05', 40 * 60 - 5],
    'a few minutes early' => [FrameAnswer::SlotFrame, '2026-12-04 15:57:00', '2026-12-04 15:57:00', 63 * 60],
    'after the last slot' => [FrameAnswer::SlotFrame, '2026-12-04 23:00:10', '2026-12-04 23:00:10', 8 * 3600 - 10],
    'rendering' => [FrameAnswer::Rendering, '2026-12-04 15:20:00', '2026-12-04 15:20:04', 60],
    'failed' => [FrameAnswer::Failed, '2026-12-04 15:20:00', '2026-12-04 15:20:04', 3600],
    'button frame' => [FrameAnswer::ButtonFrame, '2026-12-04 15:31:12', '2026-12-04 15:31:12', 28 * 60 + 48],
    'button frame, 16:00 is skipped' => [FrameAnswer::ButtonFrame, '2026-12-04 15:50:00', '2026-12-04 15:50:00', 70 * 60],
    'answer of an earlier wake' => [FrameAnswer::Rendering, '2026-12-04 15:10:00', '2026-12-04 15:20:00', 40 * 60],
    'no frame request' => [null, '2026-12-04 15:20:00', '2026-12-04 15:20:00', 40 * 60],
]);
