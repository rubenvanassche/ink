<?php

use App\Frame\Actions\PackFrameAction;
use App\Frame\Actions\UnpackFrameAction;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;

it('packs a full frame into exactly 960000 bytes', function () {
    $frame = new InkMap(1200, 1600, str_repeat("\x00", 1200 * 1600));

    expect(strlen(app(PackFrameAction::class)->execute($frame)))->toBe(960_000);
});

it('puts the left pixel in the high nibble', function () {
    $frame = new InkMap(2, 1, chr(Ink::Black->index()).chr(Ink::Red->index()));

    expect(app(PackFrameAction::class)->execute($frame))->toBe("\xF6");
});

it('uses the panel code for every ink', function (Ink $ink, int $code) {
    $frame = new InkMap(2, 1, chr($ink->index()).chr(Ink::White->index()));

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

it('survives a round trip through unpack', function () {
    $pixels = '';

    for ($i = 0; $i < 1200 * 1600; $i++) {
        $pixels .= chr(($i * 7 + intdiv($i, 1200)) % 6);
    }

    $frame = new InkMap(1200, 1600, $pixels);

    $unpacked = app(UnpackFrameAction::class)->execute(app(PackFrameAction::class)->execute($frame));

    expect($unpacked->width)->toBe(1200)
        ->and($unpacked->height)->toBe(1600)
        ->and($unpacked->pixels === $pixels)->toBeTrue();
});

it('rejects a transparent pixel', function () {
    app(PackFrameAction::class)->execute(new InkMap(2, 1, "\x00\xFF"));
})->throws(InvalidArgumentException::class);

it('rejects an unknown ink index', function () {
    app(PackFrameAction::class)->execute(new InkMap(2, 1, "\x00\x06"));
})->throws(InvalidArgumentException::class);

it('rejects an odd width', function () {
    app(PackFrameAction::class)->execute(new InkMap(3, 1, "\x00\x00\x00"));
})->throws(InvalidArgumentException::class);

it('rejects pixels that do not match the size', function () {
    app(PackFrameAction::class)->execute(new InkMap(4, 2, "\x00\x00"));
})->throws(InvalidArgumentException::class);
