<?php

use App\Frame\Actions\PackFrameAction;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;

it('packs a full frame into exactly 960000 bytes', function () {
    $frame = new InkMap(1200, 1600, str_repeat("\x00", 1200 * 1600));

    expect(strlen(app(PackFrameAction::class)->execute($frame)))->toBe(960_000);
});

it('puts the left pixel in the high nibble', function () {
    $frame = new InkMap(2, 1, chr(Ink::Black->value).chr(Ink::Red->value));

    expect(app(PackFrameAction::class)->execute($frame))->toBe("\xF6");
});

it('uses the panel code for every ink', function (Ink $ink, int $code) {
    $frame = new InkMap(2, 1, chr($ink->value).chr(Ink::White->value));

    expect(ord(app(PackFrameAction::class)->execute($frame)))->toBe($code << 4);
})->with([
    'white' => [Ink::White, 0x0],
    'black' => [Ink::Black, 0xF],
    'red' => [Ink::Red, 0x6],
    'yellow' => [Ink::Yellow, 0xB],
    'blue' => [Ink::Blue, 0xD],
    'green' => [Ink::Green, 0x2],
]);

it('packs rows from the top, left to right', function () {
    $frame = new InkMap(4, 2, "\x00\x01\x02\x03\x04\x05\x01\x00");

    expect(bin2hex(app(PackFrameAction::class)->execute($frame)))->toBe('0f6bd2f0');
});

it('rejects a transparent pixel', function () {
    app(PackFrameAction::class)->execute(new InkMap(2, 1, "\x00\xFF"));
})->throws(InvalidArgumentException::class);

it('rejects an unknown ink index', function () {
    app(PackFrameAction::class)->execute(new InkMap(2, 1, "\x00\x06"));
})->throws(InvalidArgumentException::class);
