<?php

use App\Frame\Data\SunData;

it('gives the share of the day that has passed', function (string $now, ?float $progress) {
    expect((new SunData('08:00', '18:00', $now))->progress())->toBe($progress);
})->with([
    ['07:59', null],
    ['08:00', 0.0],
    ['10:30', 0.25],
    ['13:00', 0.5],
    ['18:00', 1.0],
    ['18:01', null],
]);
