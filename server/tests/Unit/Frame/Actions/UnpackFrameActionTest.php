<?php

use App\Frame\Actions\UnpackFrameAction;
use App\Frame\Inks\Ink;

it('reads the high nibble as the left pixel', function () {
    $frame = app(UnpackFrameAction::class)->execute("\xF6\xB0", 4, 1);

    expect($frame->pixels)->toBe(
        chr(Ink::Black->index()).chr(Ink::Red->index()).chr(Ink::Yellow->index()).chr(Ink::White->index())
    );
});

it('defaults to the full frame size', function () {
    $frame = app(UnpackFrameAction::class)->execute(str_repeat("\xDD", 960_000));

    expect($frame->width)->toBe(1200)
        ->and($frame->height)->toBe(1600)
        ->and($frame->pixels === str_repeat(chr(Ink::Blue->index()), 1200 * 1600))->toBeTrue();
});

it('rejects a wrong byte count', function () {
    app(UnpackFrameAction::class)->execute(str_repeat("\x00", 959_999));
})->throws(InvalidArgumentException::class);

it('rejects a nibble that is not an ink code', function () {
    app(UnpackFrameAction::class)->execute("\x01", 2, 1);
})->throws(InvalidArgumentException::class);
