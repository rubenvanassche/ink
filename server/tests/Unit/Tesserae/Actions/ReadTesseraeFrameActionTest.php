<?php

use App\Frame\Inks\Ink;
use App\Frame\Rendering\RenderedFrame;
use App\Tesserae\Actions\ReadTesseraeFrameAction;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    fakeFramesDisk();
});

it('translates every pair of inks to the codes of the firmware, left pixel in the high nibble', function () {
    /*
     * The codes of boards/seeed_ee02.h in the Tesserae firmware v1.71.0, written out here so
     * the test does not reuse the table it checks.
     */
    $theirs = [0x1, 0x0, 0x3, 0x2, 0x5, 0x6];

    $ours = '';
    $expected = '';

    foreach (Ink::cases() as $left) {
        foreach (Ink::cases() as $right) {
            $ours .= chr(($left->code() << 4) | $right->code());
            $expected .= chr(($theirs[$left->index()] << 4) | $theirs[$right->index()]);
        }
    }

    Storage::disk('frames')->put('device/2026-12-04/1500/frame.bin', str_repeat($ours, 26_666).substr($ours, 0, 24));

    $translated = app(ReadTesseraeFrameAction::class)->execute(new RenderedFrame('device/2026-12-04/1500'));

    expect(strlen($translated))->toBe(960_000)
        ->and(substr($translated, 0, 36))->toBe($expected);
});

it('refuses a frame of the wrong length or with a nibble that is not an ink code', function (string $bytes) {
    Storage::disk('frames')->put('device/2026-12-04/1500/frame.bin', $bytes);

    app(ReadTesseraeFrameAction::class)->execute(new RenderedFrame('device/2026-12-04/1500'));
})->with([
    'too short' => [str_repeat("\x00", 1000)],
    'unknown code' => [str_repeat("\x00", 959_999)."\x01"],
])->throws(RuntimeException::class);
