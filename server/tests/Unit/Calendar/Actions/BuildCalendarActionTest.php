<?php

use App\Calendar\Actions\BuildCalendarAction;
use App\Frame\Data\DayData;
use App\Frame\Data\Enums\CalendarColor;
use App\Frame\Data\EventData;
use App\Frame\Data\LegendItemData;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['frame.calendars' => [
        ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
        ['entity' => 'calendar.papa', 'label' => 'Papa', 'colour' => 'blue'],
        ['entity' => 'calendar.oma_en_opa', 'label' => 'Oma en opa', 'colour' => 'yellow'],
    ]]);
});

function storeTimedEvent(string $entity, string $title, string $startsAtUtc, string $endsAtUtc): void
{
    CalendarEvent::query()->create([
        'calendar_id' => Calendar::query()->firstOrCreate(['entity_id' => $entity])->id,
        'key' => Str::random(),
        'title' => $title,
        'all_day' => false,
        'starts_at' => CarbonImmutable::parse($startsAtUtc, 'UTC'),
        'ends_at' => CarbonImmutable::parse($endsAtUtc, 'UTC'),
    ]);
}

function storeAllDayEvent(string $entity, string $title, string $startsOn, string $endsOn): void
{
    CalendarEvent::query()->create([
        'calendar_id' => Calendar::query()->firstOrCreate(['entity_id' => $entity])->id,
        'key' => Str::random(),
        'title' => $title,
        'all_day' => true,
        'starts_on' => $startsOn,
        'ends_on' => $endsOn,
    ]);
}

/** @return array<string, DayData> */
function buildDays(string $moment): array
{
    $weeks = app(BuildCalendarAction::class)->execute(brussels($moment));

    return collect($weeks->days)
        ->mapWithKeys(fn (DayData $day, int $index) => [$weeks->from->addDays($index)->format('Y-m-d') => $day])
        ->all();
}

/** @return array<int, string> */
function buildTitles(DayData $day): array
{
    return array_map(fn (EventData $event) => $event->title, $day->events);
}

it('lays out the six weeks of the moment with the legend of config.yaml', function () {
    $weeks = app(BuildCalendarAction::class)->execute(brussels('2027-01-14 07:00'));

    expect($weeks->from->format('Y-m-d H:i e'))->toBe('2027-01-11 00:00 Europe/Brussels')
        ->and($weeks->until->format('Y-m-d'))->toBe('2027-02-22')
        ->and($weeks->days)->toHaveCount(42)
        ->and($weeks->days[3]->today)->toBeTrue()
        ->and($weeks->legend)->toEqual([
            new LegendItemData('Thuis', CalendarColor::Black),
            new LegendItemData('Papa', CalendarColor::Blue),
            new LegendItemData('Oma en opa', CalendarColor::Purple),
        ]);
});

it('takes the colour of the calendar and skips calendars that config.yaml does not list', function () {
    storeAllDayEvent('calendar.oma_en_opa', 'Familiedag', '2027-01-20', '2027-01-21');
    storeAllDayEvent('calendar.weg', 'Oude kalender', '2027-01-20', '2027-01-21');

    expect(buildDays('2027-01-14 07:00')['2027-01-20']->events)->toEqual([new EventData('Familiedag', CalendarColor::Purple, false)]);
});

it('places a timed event on its local day', function () {
    storeTimedEvent('calendar.thuis', 'Feestje', '2027-01-15 23:30', '2027-01-16 01:00');

    $days = buildDays('2027-01-14 07:00');

    expect(buildTitles($days['2027-01-15']))->toBe([])
        ->and(buildTitles($days['2027-01-16']))->toBe(['Feestje']);
});

it('does not show an event that ends at midnight on the next day', function () {
    storeTimedEvent('calendar.thuis', 'Etentje', '2027-01-15 18:00', '2027-01-15 23:00');

    $days = buildDays('2027-01-14 07:00');

    expect(buildTitles($days['2027-01-15']))->toBe(['Etentje'])
        ->and(buildTitles($days['2027-01-16']))->toBe([]);
});

it('shows a timed event over two days on both days', function () {
    storeTimedEvent('calendar.thuis', 'Weekendje weg', '2027-01-15 17:00', '2027-01-17 15:00');

    $days = buildDays('2027-01-14 07:00');

    expect(buildTitles($days['2027-01-15']))->toBe(['Weekendje weg'])
        ->and(buildTitles($days['2027-01-16']))->toBe(['Weekendje weg'])
        ->and(buildTitles($days['2027-01-17']))->toBe(['Weekendje weg'])
        ->and(buildTitles($days['2027-01-18']))->toBe([]);
});

it('reads the end date of an all day event as the day after its last day', function () {
    storeAllDayEvent('calendar.papa', 'Verlof', '2027-01-15', '2027-01-16');
    storeAllDayEvent('calendar.papa', 'Reis', '2027-01-18', '2027-01-21');

    $days = buildDays('2027-01-14 07:00');

    expect(buildTitles($days['2027-01-15']))->toBe(['Verlof'])
        ->and(buildTitles($days['2027-01-16']))->toBe([])
        ->and($days['2027-01-18']->bars[0]->label)->toBe('Reis')
        ->and($days['2027-01-20']->bars[0]->position->value)->toBe('end')
        ->and($days['2027-01-21']->bars)->toBe([]);
});

it('places timed events on the right day around the clock changes', function () {
    storeTimedEvent('calendar.thuis', 'Vroeg', '2027-03-27 23:30', '2027-03-28 00:30');
    storeTimedEvent('calendar.thuis', 'Laat', '2027-03-28 22:30', '2027-03-28 23:00');

    $days = buildDays('2027-03-25 07:00');

    expect(buildTitles($days['2027-03-27']))->toBe([])
        ->and(buildTitles($days['2027-03-28']))->toBe(['Vroeg'])
        ->and(buildTitles($days['2027-03-29']))->toBe(['Paasmaandag', 'Laat']);

    storeTimedEvent('calendar.thuis', 'Nacht', '2026-10-24 22:30', '2026-10-24 23:30');

    $days = buildDays('2026-10-22 07:00');

    expect(buildTitles($days['2026-10-24']))->toBe([])
        ->and(buildTitles($days['2026-10-25']))->toBe(['Nacht']);
});

it('applies the event rules of config.yaml', function () {
    config(['frame.event_rules' => [
        ['match' => '^PMD', 'hide' => true],
        ['match' => 'poets', 'icon' => 'broom'],
        ['match' => '^Ouderschapsverlof', 'name' => 'Ouderschapsverlof'],
    ]]);

    storeAllDayEvent('calendar.thuis', 'PMD ophaling', '2027-01-19', '2027-01-20');
    storeTimedEvent('calendar.thuis', 'Poetsvrouw', '2027-01-20 08:00', '2027-01-20 11:00');
    storeAllDayEvent('calendar.papa', 'Ouderschapsverlof halve dag', '2027-01-25', '2027-01-26');

    $days = buildDays('2027-01-14 07:00');

    expect(buildTitles($days['2027-01-19']))->toBe([])
        ->and(buildTitles($days['2027-01-20']))->toBe([])
        ->and($days['2027-01-20']->broom)->toBeTrue()
        ->and(buildTitles($days['2027-01-25']))->toBe(['Ouderschapsverlof']);
});

it('adds the Belgian public holidays with the short names of the design', function () {
    $days = buildDays('2027-05-01 09:00');

    expect($days['2027-05-01']->events)->toEqual([new EventData('Dag vd Arbeid', null, true)])
        ->and(buildTitles($days['2027-05-06']))->toBe(['Hemelvaart'])
        ->and(buildTitles($days['2027-05-17']))->toBe(['Pinkstermaandag'])
        ->and(buildTitles($days['2027-05-07']))->toBe([]);

    expect(buildTitles(buildDays('2027-07-21 18:00')['2027-07-21']))->toBe(['Nat. feestdag'])
        ->and(buildTitles(buildDays('2027-07-21 18:00')['2027-08-15']))->toBe(['OLV Hemelvaart']);
});

it('adds the holidays of both years over the turn of the year', function () {
    $days = buildDays('2026-12-24 16:00');

    expect(buildTitles($days['2026-12-25']))->toBe(['Kerstmis'])
        ->and(buildTitles($days['2027-01-01']))->toBe(['Nieuwjaar']);
});

it('shows the birthdays of config.yaml, with and without a birth year', function () {
    config(['frame.birthdays' => [
        ['name' => 'Oma', 'date' => '1950-01-20'],
        ['name' => 'Geert', 'date' => '01-24'],
        ['name' => 'Caspar', 'date' => '2001-01-24'],
    ]]);

    $days = buildDays('2027-01-14 07:00');

    expect($days['2027-01-20']->birthday)->toBe('Oma')
        ->and($days['2027-01-24']->birthday)->toBe('Geert, Caspar')
        ->and($days['2027-01-21']->birthday)->toBeNull();
});

it('shows the birthdays of the contacts next to those of config.yaml, the same person once', function () {
    iCloudAccounts(1);

    config(['frame.birthdays' => [['name' => 'Oma', 'date' => '1950-01-20']]]);

    storeContactBirthday(1, 'Maria Claes', '1950-01-20', firstName: 'Oma');
    storeContactBirthday(1, 'Geert Wouters', '01-24');

    $days = buildDays('2027-01-14 07:00');

    expect($days['2027-01-20']->birthday)->toBe('Oma')
        ->and($days['2027-01-24']->birthday)->toBe('Geert');
});

it('shows a birthday on 29 February on 28 February in other years', function () {
    config(['frame.birthdays' => [['name' => 'Schrikkel', 'date' => '2004-02-29']]]);

    $days = buildDays('2027-02-07 10:00');

    expect($days['2027-02-28']->birthday)->toBe('Schrikkel')
        ->and($days['2027-03-01']->birthday)->toBeNull();

    $days = buildDays('2028-02-21 10:00');

    expect($days['2028-02-28']->birthday)->toBeNull()
        ->and($days['2028-02-29']->birthday)->toBe('Schrikkel');
});

it('shows only holidays and birthdays without calendars', function () {
    config(['frame.calendars' => []]);

    $weeks = app(BuildCalendarAction::class)->execute(brussels('2026-12-24 16:00'));

    expect($weeks->legend)->toBe([])
        ->and($weeks->days[4]->events)->toEqual([new EventData('Kerstmis', null, true)]);
});

it('leaves out emoji, which the frame fonts cannot draw', function () {
    storeAllDayEvent('calendar.thuis', 'Jarig! 🎉', '2027-01-15', '2027-01-16');
    storeAllDayEvent('calendar.thuis', '👨‍👩‍👧 Familiedag ☀️ buiten', '2027-01-16', '2027-01-17');
    storeAllDayEvent('calendar.thuis', '🎂', '2027-01-17', '2027-01-18');
    storeAllDayEvent('calendar.thuis', 'Crèche dicht', '2027-01-18', '2027-01-19');

    $days = buildDays('2027-01-14 07:00');

    expect(buildTitles($days['2027-01-15']))->toBe(['Jarig!'])
        ->and(buildTitles($days['2027-01-16']))->toBe(['Familiedag buiten'])
        ->and(buildTitles($days['2027-01-17']))->toBe(['🎂'])
        ->and(buildTitles($days['2027-01-18']))->toBe(['Crèche dicht']);
});

it('matches the event rules on the title with its emoji', function () {
    config(['frame.event_rules' => [['match' => '🎉', 'name' => 'Feest']]]);

    storeAllDayEvent('calendar.thuis', 'Jarig! 🎉', '2027-01-15', '2027-01-16');

    expect(buildTitles(buildDays('2027-01-14 07:00')['2027-01-15']))->toBe(['Feest']);
});

it('gives every entity of a calendar its label, colour and one legend entry', function () {
    config(['frame.calendars' => [
        ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
        ['entity' => ['calendar.kind', 'calendar.sportclub'], 'label' => 'Kind', 'colour' => 'green'],
    ]]);

    storeAllDayEvent('calendar.kind', 'Schoolreis', '2027-01-15', '2027-01-16');
    storeTimedEvent('calendar.sportclub', 'Training', '2027-01-15 17:00', '2027-01-15 18:00');

    $weeks = app(BuildCalendarAction::class)->execute(brussels('2027-01-14 07:00'));

    expect($weeks->legend)->toEqual([new LegendItemData('Thuis', CalendarColor::Black), new LegendItemData('Kind', CalendarColor::Green)])
        ->and($weeks->days[4]->events)->toEqual([
            new EventData('Schoolreis', CalendarColor::Green, false),
            new EventData('Training', CalendarColor::Green, false),
        ]);
});

it('deduplicates and joins the stored events across calendars', function () {
    storeAllDayEvent('calendar.papa', 'Verlof', '2026-12-29', '2026-12-30');
    storeAllDayEvent('calendar.thuis', 'Verlof', '2026-12-29', '2026-12-30');
    storeAllDayEvent('calendar.thuis', 'Verlof', '2026-12-30', '2026-12-31');
    storeAllDayEvent('calendar.thuis', 'verlof', '2026-12-31', '2027-01-01');

    $days = buildDays('2026-12-28 09:00');

    expect($days['2026-12-29']->bars[0]->label)->toBe('Verlof')
        ->and($days['2026-12-29']->bars[0]->color)->toBe(CalendarColor::Black)
        ->and($days['2026-12-31']->bars[0]->position->value)->toBe('end')
        ->and(buildTitles($days['2026-12-29']))->toBe([]);
});
