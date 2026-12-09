<?php

use App\Frame\DateCards\Rules\ClockChange;

it('falls on the days the clock moves in the timezone', function (string $day, bool $falls) {
    expect((new ClockChange)->fallsOn(brussels($day), null))->toBe($falls);
})->with([
    ['2027-03-28', true],
    ['2027-03-27', false],
    ['2027-03-29', false],
    ['2027-10-31', true],
    ['2026-10-25', true],
    ['2026-03-29', true],
]);
