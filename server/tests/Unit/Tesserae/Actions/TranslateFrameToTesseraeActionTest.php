<?php

use App\Frame\Actions\PackFrameAction;
use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMap;
use App\Tesserae\Actions\TranslateFrameToTesseraeAction;

/*
 * The codes of boards/seeed_ee02.h in the Tesserae firmware v1.71.0, written out here so the
 * test does not reuse the table it checks.
 */
dataset('tesserae codes', [
    'white' => [Ink::White, 0x1],
    'black' => [Ink::Black, 0x0],
    'red' => [Ink::Red, 0x3],
    'yellow' => [Ink::Yellow, 0x2],
    'blue' => [Ink::Blue, 0x5],
    'green' => [Ink::Green, 0x6],
]);

it('puts every ink in the high nibble for the left pixel and the low nibble for the right one', function (Ink $ink, int $code) {
    $translate = new TranslateFrameToTesseraeAction;

    foreach ([[Ink::White, 0x1], [Ink::Black, 0x0], [Ink::Red, 0x3], [Ink::Yellow, 0x2], [Ink::Blue, 0x5], [Ink::Green, 0x6]] as [$other, $otherCode]) {
        expect(ord($translate->execute(chr(($ink->code() << 4) | $other->code()))))->toBe(($code << 4) | $otherCode)
            ->and(ord($translate->execute(chr(($other->code() << 4) | $ink->code()))))->toBe(($otherCode << 4) | $code);
    }
})->with('tesserae codes');

it('translates a packed frame of 1200 by 1600 pixels into exactly 960,000 bytes in the same order', function () {
    $inks = Ink::cases();
    $pixels = '';

    for ($i = 0; $i < 1200 * 1600; $i++) {
        $pixels .= chr($inks[intdiv($i, 7) % 6]->index());
    }

    $packed = (new PackFrameAction)->execute(new InkMap(1200, 1600, $pixels));
    $translated = (new TranslateFrameToTesseraeAction)->execute($packed);

    $expected = [Ink::White->index() => 0x1, Ink::Black->index() => 0x0, Ink::Red->index() => 0x3, Ink::Yellow->index() => 0x2, Ink::Blue->index() => 0x5, Ink::Green->index() => 0x6];

    expect(strlen($translated))->toBe(960_000);

    foreach ([0, 1, 599, 600, 123_457, 959_999] as $byte) {
        $left = $expected[ord($pixels[$byte * 2])];
        $right = $expected[ord($pixels[$byte * 2 + 1])];

        expect(ord($translated[$byte]))->toBe(($left << 4) | $right);
    }
});

it('never produces a code the firmware would paint black by mistake', function () {
    $translate = new TranslateFrameToTesseraeAction;

    $all = '';

    foreach (Ink::cases() as $left) {
        foreach (Ink::cases() as $right) {
            $all .= chr(($left->code() << 4) | $right->code());
        }
    }

    foreach (str_split($translate->execute($all)) as $byte) {
        expect([ord($byte) >> 4, ord($byte) & 0x0F])->each->toBeIn([0x0, 0x1, 0x2, 0x3, 0x5, 0x6]);
    }
});

it('refuses a frame with a nibble that is not an ink code', function () {
    (new TranslateFrameToTesseraeAction)->execute("\x00\x01");
})->throws(InvalidArgumentException::class);
