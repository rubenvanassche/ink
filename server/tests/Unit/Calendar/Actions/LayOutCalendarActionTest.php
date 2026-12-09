<?php

use App\Calendar\Actions\LayOutCalendarAction;
use App\Calendar\CalendarEntry;
use App\Frame\Data\BarSegmentData;
use App\Frame\Data\DayData;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\EventData;
use Carbon\CarbonImmutable;

function layOutDay(string $date): CarbonImmutable
{
    return brussels($date)->startOfDay();
}

function layOutAllDay(string $title, string $first, ?string $last = null, CalendarColor $color = CalendarColor::Green, int $order = 0): CalendarEntry
{
    return new CalendarEntry($title, layOutDay($first), layOutDay($last ?? $first), color: $color, order: $order);
}

function layOutTimed(string $title, string $start, ?string $lastDay = null, CalendarColor $color = CalendarColor::Black, int $order = 0): CalendarEntry
{
    return new CalendarEntry($title, layOutDay($start), layOutDay($lastDay ?? $start), brussels($start), $color, order: $order);
}

/**
 * @param  array<int, CalendarEntry>  $entries
 * @return array<string, DayData> by date
 */
function layOut(string $today, array $entries, array $birthdays = []): array
{
    $days = app(LayOutCalendarAction::class)->execute(layOutDay($today), collect($entries), $birthdays);

    $first = layOutDay($today)->startOfWeek(CarbonImmutable::MONDAY);

    return collect($days)
        ->mapWithKeys(fn (DayData $day, int $index) => [$first->addDays($index)->format('Y-m-d') => $day])
        ->all();
}

/** @return array<int, string> */
function titles(DayData $day): array
{
    return array_map(fn (EventData $event) => $event->title, $day->events);
}

/** @return array<int, string> */
function bars(DayData $day): array
{
    return array_map(
        fn (BarSegmentData $bar) => $bar->color === null
            ? 'gap'
            : trim("{$bar->color->value} {$bar->position->value} {$bar->label}"),
        $day->bars,
    );
}

it('shows six weeks from the Monday of the week of today, with past days, today and weekends', function () {
    $days = layOut('2027-01-14', []);

    expect($days)->toHaveCount(42)
        ->and(array_key_first($days))->toBe('2027-01-11')
        ->and(array_key_last($days))->toBe('2027-02-21')
        ->and($days['2027-01-13']->past)->toBeTrue()
        ->and($days['2027-01-13']->today)->toBeFalse()
        ->and($days['2027-01-14']->past)->toBeFalse()
        ->and($days['2027-01-14']->today)->toBeTrue()
        ->and($days['2027-01-15']->today)->toBeFalse()
        ->and($days['2027-01-16']->weekend)->toBeTrue()
        ->and($days['2027-01-17']->weekend)->toBeTrue()
        ->and($days['2027-01-18']->weekend)->toBeFalse();
});

it('labels the first of a month with the month, as the scenarios do', function () {
    $days = layOut('2027-01-14', []);

    expect($days['2027-01-11']->label)->toBe('11')
        ->and($days['2027-01-31']->label)->toBe('31')
        ->and($days['2027-02-01']->label)->toBe('1 feb');
});

it('starts on the Monday when today is a Sunday', function () {
    $days = layOut('2027-02-07', []);

    expect(array_key_first($days))->toBe('2027-02-01')
        ->and($days['2027-02-01']->label)->toBe('1 feb')
        ->and($days['2027-02-07']->today)->toBeTrue();
});

it('puts holidays first, then all day events, then timed events by start time, without hours', function () {
    $days = layOut('2027-01-14', [
        layOutTimed('Kapper', '2027-01-15 16:00'),
        layOutTimed('Ontbijt', '2027-01-15 08:30', color: CalendarColor::Blue),
        layOutAllDay('Thuiswerk', '2027-01-15', color: CalendarColor::Blue),
    ]);

    expect(titles($days['2027-01-15']))->toBe(['Thuiswerk', 'Ontbijt', 'Kapper'])
        ->and($days['2027-01-15']->events[0]->color)->toBe(CalendarColor::Blue);

    $days = layOut('2027-01-14', [
        layOutAllDay('Verlof', '2027-05-01', color: CalendarColor::Blue),
        new CalendarEntry('Dag vd Arbeid', layOutDay('2027-05-01'), layOutDay('2027-05-01'), holiday: true),
    ]);

    expect($days)->not->toHaveKey('2027-05-01');

    $days = layOut('2027-04-28', [
        layOutAllDay('Verlof', '2027-05-01', color: CalendarColor::Blue),
        new CalendarEntry('Dag vd Arbeid', layOutDay('2027-05-01'), layOutDay('2027-05-01'), holiday: true),
    ]);

    expect(titles($days['2027-05-01']))->toBe(['Dag vd Arbeid', 'Verlof'])
        ->and($days['2027-05-01']->events[0])->toEqual(new EventData('Dag vd Arbeid', null, true));
});

it('orders events that start at the same time by the calendar order of config.yaml', function () {
    $days = layOut('2027-01-14', [
        layOutTimed('Zwemmen', '2027-01-15 10:00', order: 3),
        layOutTimed('Afspraak', '2027-01-15 10:00', order: 1),
    ]);

    expect(titles($days['2027-01-15']))->toBe(['Afspraak', 'Zwemmen']);
});

it('shows up to three lines, and two lines and the count of the rest when there are more', function (int $count, array $expected) {
    $entries = collect(range(1, $count))
        ->map(fn (int $hour) => layOutTimed("Afspraak {$hour}", sprintf('2027-01-15 %02d:00', $hour + 8)))
        ->all();

    $day = layOut('2027-01-14', $entries)['2027-01-15'];

    expect(titles($day))->toBe($expected);
})->with([
    'three' => [3, ['Afspraak 1', 'Afspraak 2', 'Afspraak 3']],
    'four' => [4, ['Afspraak 1', 'Afspraak 2', '+2']],
    'five' => [5, ['Afspraak 1', 'Afspraak 2', '+3']],
]);

it('marks the count line so it gets no colour stripe', function () {
    $day = layOut('2027-01-14', [
        layOutTimed('Een', '2027-01-15 09:00'),
        layOutTimed('Twee', '2027-01-15 10:00'),
        layOutTimed('Drie', '2027-01-15 11:00'),
        layOutTimed('Vier', '2027-01-15 12:00'),
    ])['2027-01-15'];

    expect($day->events[2])->toEqual(new EventData('+2', null, false, more: true));
});

it('counts bars as lines', function () {
    $days = layOut('2027-01-14', [
        layOutAllDay('Vakantie', '2027-01-18', '2027-01-22'),
        layOutTimed('Een', '2027-01-19 09:00'),
        layOutTimed('Twee', '2027-01-19 10:00'),
        layOutTimed('Drie', '2027-01-20 10:00'),
        layOutTimed('Vier', '2027-01-20 11:00'),
        layOutTimed('Vijf', '2027-01-20 12:00'),
    ]);

    expect(titles($days['2027-01-19']))->toBe(['Een', 'Twee'])
        ->and(titles($days['2027-01-20']))->toBe(['Drie', '+2']);

    $days = layOut('2027-01-14', [
        layOutAllDay('Vakantie', '2027-01-18', '2027-01-22'),
        layOutAllDay('Verlof', '2027-01-19', '2027-01-21', CalendarColor::Blue),
        layOutTimed('Een', '2027-01-20 09:00'),
        layOutTimed('Twee', '2027-01-20 10:00'),
    ]);

    expect(titles($days['2027-01-20']))->toBe(['+2']);
});

it('draws an all day event of several days as one bar with its label on the first day', function () {
    $days = layOut('2027-01-14', [layOutAllDay('Krokusvakantie', '2027-02-08', '2027-02-14')]);

    expect(bars($days['2027-02-07']))->toBe([])
        ->and(bars($days['2027-02-08']))->toBe(['green start Krokusvakantie'])
        ->and(bars($days['2027-02-09']))->toBe(['green middle'])
        ->and(bars($days['2027-02-13']))->toBe(['green middle'])
        ->and(bars($days['2027-02-14']))->toBe(['green end'])
        ->and(bars($days['2027-02-15']))->toBe([])
        ->and(titles($days['2027-02-08']))->toBe([]);
});

it('shows an all day event of one day as a line, not a bar', function () {
    $days = layOut('2027-01-14', [layOutAllDay('Verlof', '2027-01-15', color: CalendarColor::Red)]);

    expect(bars($days['2027-01-15']))->toBe([])
        ->and($days['2027-01-15']->events)->toEqual([new EventData('Verlof', CalendarColor::Red, false)]);
});

it('continues a bar on the next row and repeats its label there', function () {
    $days = layOut('2027-07-21', [layOutAllDay('Reis', '2027-07-31', '2027-08-08')]);

    expect(bars($days['2027-07-31']))->toBe(['green start Reis'])
        ->and(bars($days['2027-08-01']))->toBe(['green middle'])
        ->and(bars($days['2027-08-02']))->toBe(['green middle Reis'])
        ->and(bars($days['2027-08-03']))->toBe(['green middle'])
        ->and(bars($days['2027-08-08']))->toBe(['green end']);
});

it('labels a bar that started before the six weeks on the first day it shows', function () {
    $days = layOut('2027-01-14', [layOutAllDay('Kerstvakantie', '2026-12-26', '2027-01-12')]);

    expect(bars($days['2027-01-11']))->toBe(['green middle Kerstvakantie'])
        ->and(bars($days['2027-01-12']))->toBe(['green end']);
});

it('puts a second bar in the second track', function () {
    $days = layOut('2026-12-24', [
        layOutAllDay('Crèche dicht', '2026-12-21', '2027-01-01'),
        layOutAllDay('Mama verlof', '2026-12-29', '2026-12-31', CalendarColor::Red),
    ]);

    expect(bars($days['2026-12-28']))->toBe(['green middle Crèche dicht'])
        ->and(bars($days['2026-12-29']))->toBe(['green middle', 'red start Mama verlof'])
        ->and(bars($days['2026-12-31']))->toBe(['green middle', 'red end'])
        ->and(bars($days['2027-01-01']))->toBe(['green end']);
});

it('gives the longer of two bars that start on the same day the first track', function () {
    $days = layOut('2027-01-14', [
        layOutAllDay('Kort', '2027-01-18', '2027-01-19', CalendarColor::Blue),
        layOutAllDay('Lang', '2027-01-18', '2027-01-22'),
    ]);

    expect(bars($days['2027-01-18']))->toBe(['green start Lang', 'blue start Kort'])
        ->and(bars($days['2027-01-20']))->toBe(['green middle']);
});

it('keeps the first track empty while a bar in the second track continues', function () {
    $days = layOut('2027-01-14', [
        layOutAllDay('Eerst', '2027-01-18', '2027-01-20'),
        layOutAllDay('Daarna', '2027-01-19', '2027-01-22', CalendarColor::Blue),
    ]);

    expect(bars($days['2027-01-20']))->toBe(['green end', 'blue middle'])
        ->and(bars($days['2027-01-21']))->toBe(['gap', 'blue middle'])
        ->and(bars($days['2027-01-22']))->toBe(['gap', 'blue end'])
        ->and(titles($days['2027-01-21']))->toBe([]);
});

it('shows a third overlapping bar as a line on each of its days in that row', function () {
    $days = layOut('2027-01-14', [
        layOutAllDay('Een', '2027-01-18', '2027-01-24'),
        layOutAllDay('Twee', '2027-01-18', '2027-01-23', CalendarColor::Blue),
        layOutAllDay('Drie', '2027-01-20', '2027-01-26', CalendarColor::Red),
    ]);

    expect(bars($days['2027-01-20']))->toBe(['green middle', 'blue middle'])
        ->and($days['2027-01-20']->events)->toEqual([new EventData('Drie', CalendarColor::Red, false)])
        ->and(titles($days['2027-01-24']))->toBe(['Drie'])
        ->and(bars($days['2027-01-24']))->toBe(['green end'])
        ->and(bars($days['2027-01-25']))->toBe(['red middle Drie'])
        ->and(bars($days['2027-01-26']))->toBe(['red end'])
        ->and(titles($days['2027-01-25']))->toBe([]);
});

it('runs a bar over the turn of the year', function () {
    $days = layOut('2026-12-28', [layOutAllDay('Kerstvakantie', '2026-12-30', '2027-01-03')]);

    expect(array_key_first($days))->toBe('2026-12-28')
        ->and($days['2027-01-01']->label)->toBe('1 jan')
        ->and(bars($days['2026-12-31']))->toBe(['green middle'])
        ->and(bars($days['2027-01-01']))->toBe(['green middle'])
        ->and(bars($days['2027-01-03']))->toBe(['green end']);
});

it('keeps one cell per day over the clock changes', function (string $today, string $change) {
    $days = layOut($today, [layOutAllDay('Weekend', $change, layOutDay($change)->addDay()->format('Y-m-d'))]);

    $dates = array_keys($days);

    expect($dates)->toBe(collect(range(0, 41))->map(fn (int $offset) => layOutDay($dates[0])->addDays($offset)->format('Y-m-d'))->all())
        ->and(bars($days[$change]))->toBe(['green start Weekend']);
})->with([
    'summer time' => ['2027-03-25', '2027-03-28'],
    'winter time' => ['2026-10-22', '2026-10-25'],
]);

it('shows the broom instead of an event that a rule turned into an icon', function () {
    $days = layOut('2027-01-14', [
        (layOutTimed('Poetsvrouw', '2027-01-20 09:00'))->with(icon: 'broom'),
    ]);

    expect($days['2027-01-20']->broom)->toBeTrue()
        ->and(titles($days['2027-01-20']))->toBe([])
        ->and($days['2027-01-21']->broom)->toBeFalse();
});

it('shows the birthdays of a day after the cake', function () {
    $days = layOut('2027-01-14', [], ['2027-01-20' => ['Oma'], '2027-01-24' => ['Geert', 'Caspar']]);

    expect($days['2027-01-20']->birthday)->toBe('Oma')
        ->and($days['2027-01-24']->birthday)->toBe('Geert, Caspar')
        ->and($days['2027-01-21']->birthday)->toBeNull();
});

it('shows a timed event on every day it touches', function () {
    $days = layOut('2027-01-14', [
        layOutTimed('Weekendje weg', '2027-01-15 18:00', '2027-01-17'),
        layOutTimed('Brunch', '2027-01-16 10:00'),
    ]);

    expect(titles($days['2027-01-15']))->toBe(['Weekendje weg'])
        ->and(titles($days['2027-01-16']))->toBe(['Weekendje weg', 'Brunch'])
        ->and(titles($days['2027-01-17']))->toBe(['Weekendje weg'])
        ->and(bars($days['2027-01-16']))->toBe([]);
});

it('lets a label run over all days of its bar in the row', function () {
    $days = layOut('2027-01-14', [
        layOutAllDay('Weekend aan zee', '2027-01-22', '2027-01-25'),
        layOutAllDay('Reis', '2027-02-02', '2027-02-04'),
        layOutAllDay('Stage', '2027-02-11', '2027-02-19'),
    ]);

    $label = fn (string $day, int $track = 0) => [$days[$day]->bars[$track]->labelDays, $days[$day]->bars[$track]->labelReachesEnd];

    expect($label('2027-01-22'))->toBe([3, false])
        ->and($label('2027-01-25'))->toBe([1, false])
        ->and($days['2027-01-25']->bars[0]->label)->toBe('Weekend aan zee')
        ->and($label('2027-02-02'))->toBe([3, true])
        ->and($label('2027-02-11'))->toBe([4, false])
        ->and($label('2027-02-15'))->toBe([5, true])
        ->and($days['2027-02-16']->bars[0]->labelDays)->toBe(1);
});

it('lets the label of the second track run over its bar too', function () {
    $days = layOut('2027-01-14', [
        layOutAllDay('Lang', '2027-01-18', '2027-01-24'),
        layOutAllDay('Kort', '2027-01-19', '2027-01-21', CalendarColor::Blue),
    ]);

    expect($days['2027-01-19']->bars[1]->label)->toBe('Kort')
        ->and($days['2027-01-19']->bars[1]->labelDays)->toBe(3)
        ->and($days['2027-01-19']->bars[1]->labelReachesEnd)->toBeTrue()
        ->and($days['2027-01-18']->bars[0]->labelDays)->toBe(7)
        ->and($days['2027-01-18']->bars[0]->labelReachesEnd)->toBeTrue();
});
