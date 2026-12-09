<?php

use App\Frame\Data\BarSegmentData;
use App\Frame\Data\DayData;
use App\Frame\Data\Enums\BarPosition;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\Enums\Layer;
use App\Frame\Data\Enums\Theme;
use App\Frame\Data\EventData;
use App\Frame\Data\RenderSettingsData;
use Illuminate\Support\Facades\Blade;

function renderDay(DayData $day): string
{
    return Blade::render('<x-frame.day :day="$day" :settings="$settings" />', [
        'day' => $day,
        'settings' => new RenderSettingsData(Theme::Ink, Layer::Full, ['broom' => 'right', 'birthday' => 'black']),
    ]);
}

it('keeps an empty first track so a bar in the second track stays on its line', function () {
    $html = renderDay(new DayData('21', false, false, false, null, false, [
        new BarSegmentData(null, BarPosition::Middle, null),
        new BarSegmentData(CalendarColor::Blue, BarPosition::Middle, null),
    ], []));

    expect($html)->toContain('<span class="br gap"></span>')
        ->and(preg_match_all('/class="br[ "]/', $html))->toBe(2);
});

it('draws the count of hidden events without a colour stripe', function () {
    $html = renderDay(new DayData('21', false, false, false, null, false, [], [
        new EventData('Kapper', CalendarColor::Black, false),
        new EventData('+2', null, false, more: true),
    ]));

    expect($html)->toMatch('/<span class="e more ?">\+2<\/span>/')
        ->and($html)->toContain('<span class="e black">Kapper</span>');
});

it('tells the label over how many days it may run and where the bar ends', function () {
    $html = renderDay(new DayData('2', false, false, false, null, false, [
        new BarSegmentData(CalendarColor::Green, BarPosition::Start, 'Reis', 3, true),
    ], []));

    expect($html)->toContain('<span class="bl" style="--days: 3; --right-inset: 16px;">Reis</span>');

    $html = renderDay(new DayData('2', false, false, false, null, false, [
        new BarSegmentData(CalendarColor::Green, BarPosition::Middle, 'Reis', 4, false),
    ], []));

    expect($html)->toContain('<span class="bl" style="--days: 4;">Reis</span>');

    $html = renderDay(new DayData('2', false, false, false, null, false, [
        new BarSegmentData(CalendarColor::Green, BarPosition::Single, 'Reis'),
    ], []));

    expect($html)->toContain('<span class="bl">Reis</span>');
});
