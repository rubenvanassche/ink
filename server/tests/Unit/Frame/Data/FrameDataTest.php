<?php

use App\Frame\Scenarios\ScenarioRepository;
use Carbon\CarbonImmutable;

it('formats the footer with weekday, date and hour', function (string $moment, string $expected) {
    $frame = app(ScenarioRepository::class)->find('2027-02-07_1000_gewone-dag');

    $frame->updatedAt = CarbonImmutable::parse($moment);

    expect($frame->updatedLabel())->toBe($expected);
})->with([
    ['2027-02-07T10:00:00+01:00', 'Bijgewerkt zo 7 feb · 10u'],
    ['2027-01-14T07:00:00+01:00', 'Bijgewerkt do 14 jan · 7u'],
    ['2027-03-01T23:00:00+01:00', 'Bijgewerkt ma 1 mrt · 23u'],
]);
