<?php

use App\Calendar\Actions\CombineCalendarEntriesAction;
use App\Calendar\CalendarEntry;
use App\Frame\Data\Enums\CalendarColor;
use Carbon\CarbonImmutable;

function combineDay(string $date): CarbonImmutable
{
    return brussels($date)->startOfDay();
}

function combineAllDay(string $title, string $first, ?string $last = null, int $order = 0, CalendarColor $color = CalendarColor::Black): CalendarEntry
{
    return new CalendarEntry($title, combineDay($first), combineDay($last ?? $first), color: $color, order: $order);
}

function combineTimed(string $title, string $start, int $order = 0, CalendarColor $color = CalendarColor::Black): CalendarEntry
{
    return new CalendarEntry($title, combineDay($start), combineDay($start), brussels($start), $color, order: $order);
}

/** @return array<int, string> "title first..last colour" per entry, sorted */
function combine(CalendarEntry ...$entries): array
{
    return app(CombineCalendarEntriesAction::class)
        ->execute(collect($entries))
        ->map(fn (CalendarEntry $entry) => trim(sprintf(
            '%s %s..%s %s %s',
            $entry->title,
            $entry->firstDay->format('m-d'),
            $entry->lastDay->format('m-d'),
            $entry->color?->value,
            $entry->isAllDay() ? '' : $entry->startsAt->format('H:i'),
        )))
        ->sort()
        ->values()
        ->all();
}

it('shows the same event on the same day once, in the colour of the first calendar of config.yaml', function () {
    expect(combine(
        combineAllDay('Verlof', '2027-01-15', order: 2, color: CalendarColor::Green),
        combineAllDay('Verlof', '2027-01-15', order: 0, color: CalendarColor::Black),
        combineAllDay('Verlof', '2027-01-15', order: 0, color: CalendarColor::Black),
    ))->toBe(['Verlof 01-15..01-15 black']);
});

it('compares titles trimmed and without regard to case', function () {
    expect(combine(
        combineTimed('Kapper ', '2027-01-15 10:00'),
        combineTimed('kapper', '2027-01-15 10:00', order: 1, color: CalendarColor::Blue),
        combineTimed('Kapperszaak', '2027-01-15 10:00'),
    ))->toBe(['Kapper  01-15..01-15 black 10:00', 'Kapperszaak 01-15..01-15 black 10:00']);
});

it('keeps the all day event when the same title is also a timed event that day', function () {
    expect(combine(
        combineTimed('Zwemmen', '2027-01-15 10:00', order: 0),
        combineAllDay('Zwemmen', '2027-01-15', order: 1, color: CalendarColor::Green),
    ))->toBe(['Zwemmen 01-15..01-15 green']);
});

it('shows the same timed event twice on one day once, the earliest of the first calendar', function () {
    expect(combine(
        combineTimed('Training', '2027-01-15 18:00'),
        combineTimed('Training', '2027-01-15 09:00'),
    ))->toBe(['Training 01-15..01-15 black 09:00']);
});

it('lets a bar cover a one day event with the same title inside it', function () {
    expect(combine(
        combineAllDay('Krokusvakantie', '2027-02-10', order: 0),
        combineAllDay('Krokusvakantie', '2027-02-08', '2027-02-14', order: 1, color: CalendarColor::Green),
        combineAllDay('Krokusvakantie', '2027-02-16', order: 0),
    ))->toBe(['Krokusvakantie 02-08..02-14 green', 'Krokusvakantie 02-16..02-16 black']);
});

it('keeps the same title on different days', function () {
    expect(combine(
        combineTimed('Kapper', '2027-01-15 10:00'),
        combineTimed('Kapper', '2027-01-18 10:00'),
    ))->toHaveCount(2);
});

it('joins all day events of following days into one entry', function () {
    expect(combine(
        combineAllDay('Mama verlof', '2026-12-29', order: 1, color: CalendarColor::Red),
        combineAllDay('Mama verlof', '2026-12-31', order: 1, color: CalendarColor::Red),
        combineAllDay('mama verlof ', '2026-12-30', order: 1, color: CalendarColor::Red),
    ))->toBe(['Mama verlof 12-29..12-31 red']);
});

it('joins an entry with a bar that it touches or overlaps', function () {
    expect(combine(
        combineAllDay('Reis', '2027-07-31', '2027-08-04'),
        combineAllDay('Reis', '2027-08-05'),
        combineAllDay('Reis', '2027-08-04', '2027-08-08'),
    ))->toBe(['Reis 07-31..08-08 black']);
});

it('keeps entries apart when a day lies between them, a weekend too', function () {
    expect(combine(
        combineAllDay('Thuiswerk', '2027-01-14'),
        combineAllDay('Thuiswerk', '2027-01-15'),
        combineAllDay('Thuiswerk', '2027-01-18'),
        combineAllDay('Thuiswerk', '2027-01-20'),
    ))->toBe(['Thuiswerk 01-14..01-15 black', 'Thuiswerk 01-18..01-18 black', 'Thuiswerk 01-20..01-20 black']);
});

it('joins only within one legend entry', function () {
    expect(combine(
        combineAllDay('Verlof', '2027-01-14', order: 0),
        combineAllDay('Verlof', '2027-01-15', order: 1, color: CalendarColor::Blue),
    ))->toBe(['Verlof 01-14..01-14 black', 'Verlof 01-15..01-15 blue']);
});

it('deduplicates before it joins, so duplicates across calendars join into one bar', function () {
    expect(combine(
        combineAllDay('Verlof', '2027-01-14', order: 0),
        combineAllDay('Verlof', '2027-01-14', order: 1, color: CalendarColor::Blue),
        combineAllDay('Verlof', '2027-01-15', order: 0),
        combineAllDay('Verlof', '2027-01-15', order: 1, color: CalendarColor::Blue),
    ))->toBe(['Verlof 01-14..01-15 black']);
});

it('never joins timed events', function () {
    expect(combine(
        combineTimed('Nachtdienst', '2027-01-14 22:00'),
        combineTimed('Nachtdienst', '2027-01-15 22:00'),
    ))->toHaveCount(2);
});

it('leaves holidays and icons alone', function () {
    $holiday = new CalendarEntry('Kerstmis', combineDay('2026-12-25'), combineDay('2026-12-25'), holiday: true);
    $broom = combineTimed('Poetsvrouw', '2026-12-23 09:00')->with(icon: 'broom');

    $entries = app(CombineCalendarEntriesAction::class)->execute(collect([
        $holiday,
        combineAllDay('Kerstmis', '2026-12-25'),
        $broom,
        $broom,
    ]));

    expect($entries)->toHaveCount(4)
        ->and($entries->filter->holiday)->toHaveCount(1);
});
