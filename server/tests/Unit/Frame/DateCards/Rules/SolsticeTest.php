<?php

use App\Frame\DateCards\Rules\Solstice;

it('finds the moment of the solstice within a few minutes', function (int $year, bool $june, string $moment) {
    expect(abs(Solstice::moment($year, $june)->getTimestamp() - strtotime($moment)))->toBeLessThan(180);
})->with([
    [2024, true, '2024-06-20 20:51 UTC'],
    [2024, false, '2024-12-21 09:20 UTC'],
    [2026, true, '2026-06-21 08:24 UTC'],
    [2026, false, '2026-12-21 20:50 UTC'],
    [2027, false, '2027-12-22 02:42 UTC'],
    [2028, true, '2028-06-20 20:02 UTC'],
]);

it('falls on the local day of the solstice', function (string $day, bool $june, bool $falls) {
    expect((new Solstice($june))->fallsOn(brussels($day), null))->toBe($falls);
})->with([
    ['2027-12-21', false, false],
    ['2027-12-22', false, true],
    ['2028-06-20', true, true],
    ['2028-06-21', true, false],
    ['2026-12-21', false, true],
]);
