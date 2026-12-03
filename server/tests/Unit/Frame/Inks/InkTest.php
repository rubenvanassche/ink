<?php

use App\Frame\Inks\Ink;

it('has an index and a panel code per ink', function (Ink $ink, int $index, int $code) {
    expect($ink->index())->toBe($index)
        ->and($ink->code())->toBe($code)
        ->and(Ink::fromIndex($index))->toBe($ink);
})->with([
    [Ink::White, 0, 0x0],
    [Ink::Black, 1, 0xF],
    [Ink::Red, 2, 0x6],
    [Ink::Yellow, 3, 0xB],
    [Ink::Blue, 4, 0xD],
    [Ink::Green, 5, 0x2],
]);

it('rejects an unknown index', function () {
    Ink::fromIndex(6);
})->throws(ValueError::class);
