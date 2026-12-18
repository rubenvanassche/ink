<?php

use App\Frame\Data\DayData;
use App\Frame\Data\WidgetData;
use App\Frame\DateCards\Decoration;
use App\Photos\FramePhoto;
use Carbon\CarbonImmutable;

it('reads every scenario, with a date card drawing made for its day and month', function (string $slug) {
    $frame = scenario($slug);

    expect($frame->days)->toHaveCount(42)->each->toBeInstanceOf(DayData::class)
        ->and($frame->widgets)->toHaveCount(4)->each->toBeInstanceOf(WidgetData::class)
        ->and(collect($frame->days)->where('today', true))->toHaveCount(1)
        ->and(FramePhoto::pathOf($frame->photo))->toBeFile();

    if ($frame->dateCard->decoration !== null) {
        $drawing = Decoration::from($frame->dateCard->decoration)->drawing();

        expect((int) $frame->dateCard->day)->toBeIn($drawing->days())
            ->and($frame->dateCard->month)->toBeIn($drawing->months());
    }
})->with(fn () => scenarioSlugs());

it('formats the footer with weekday, date and hour', function (string $moment, string $expected) {
    $frame = scenario('2027-02-07_1000_gewone-dag');

    $frame->updatedAt = CarbonImmutable::parse($moment);

    expect($frame->updatedLabel())->toBe($expected);
})->with([
    ['2027-02-07T10:00:00+01:00', 'Bijgewerkt zo 7 feb · 10u'],
    ['2027-01-14T07:00:00+01:00', 'Bijgewerkt do 14 jan · 7u'],
    ['2027-03-01T23:00:00+01:00', 'Bijgewerkt ma 1 mrt · 23u'],
]);
