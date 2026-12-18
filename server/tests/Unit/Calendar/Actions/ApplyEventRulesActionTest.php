<?php

use App\Calendar\Actions\ApplyEventRulesAction;
use App\Calendar\CalendarEntry;
use App\Frame\Data\Enums\CalendarColor;

function ruleEntry(string $title): CalendarEntry
{
    $day = brussels('2027-01-15')->startOfDay();

    return new CalendarEntry($title, $day, $day, color: CalendarColor::Red, order: 2);
}

/** @return array<int, array{string, ?string}> title and icon of every entry that stays */
function applyRules(array $rules, string ...$titles): array
{
    config(['frame.event_rules' => $rules]);

    return app(ApplyEventRulesAction::class)
        ->execute(collect($titles)->map(ruleEntry(...)))
        ->map(fn (CalendarEntry $entry) => [$entry->title, $entry->icon])
        ->all();
}

it('keeps every event when there are no rules', function () {
    expect(applyRules([], 'Kapper', 'PMD'))->toBe([['Kapper', null], ['PMD', null]]);
});

it('hides an event', function () {
    expect(applyRules([['match' => '^(PMD|Papier)', 'hide' => true]], 'PMD ophaling', 'Papier en karton', 'Kapper'))
        ->toBe([['Kapper', null]]);
});

it('gives an event a short name and keeps the rest of it', function () {
    config(['frame.event_rules' => [['match' => '^Ouderschapsverlof', 'name' => 'Ouderschapsverlof']]]);

    $entry = app(ApplyEventRulesAction::class)->execute(collect([ruleEntry('Ouderschapsverlof mama (halve dag)')]))->sole();

    expect($entry->title)->toBe('Ouderschapsverlof')
        ->and($entry->color)->toBe(CalendarColor::Red)
        ->and($entry->order)->toBe(2)
        ->and($entry->firstDay->format('Y-m-d'))->toBe('2027-01-15');
});

it('turns an event into an icon', function () {
    expect(applyRules([['match' => 'poets', 'icon' => 'broom']], 'Poetsvrouw'))->toBe([['Poetsvrouw', 'broom']]);
});

it('matches anywhere in the title and ignores case', function () {
    expect(applyRules([['match' => 'poets', 'icon' => 'broom']], 'De POETSHULP komt'))->toBe([['De POETSHULP komt', 'broom']]);
});

it('respects case when the pattern says so', function () {
    expect(applyRules([['match' => '(?-i)Poets', 'hide' => true]], 'poets', 'Poets'))->toBe([['poets', null]]);
});

it('applies the first rule that matches, in the order of config.yaml', function () {
    $rules = [
        ['match' => 'verlof', 'name' => 'Verlof'],
        ['match' => 'ouderschapsverlof', 'hide' => true],
    ];

    expect(applyRules($rules, 'Ouderschapsverlof'))->toBe([['Verlof', null]]);
});

it('treats a tilde in the pattern as an ordinary character', function () {
    expect(applyRules([['match' => 'a~b', 'hide' => true]], 'a~b', 'ab'))->toBe([['ab', null]]);
});

it('applies a rule with a calendar only to the events of that calendar', function (string $calendar, array $expected) {
    config(['frame.calendars' => [
        ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
        ['entity' => ['calendar.kind', 'calendar.sportclub'], 'label' => 'Kind', 'colour' => 'green'],
    ]]);

    config(['frame.event_rules' => [['match' => '^Training', 'calendar' => $calendar, 'name' => 'Sport']]]);

    $day = brussels('2027-01-15')->startOfDay();

    $titles = app(ApplyEventRulesAction::class)
        ->execute(collect(['calendar.thuis', 'calendar.kind', 'calendar.sportclub'])
            ->map(fn (string $entity) => new CalendarEntry('Training', $day, $day, calendar: $entity)))
        ->map(fn (CalendarEntry $entry) => "{$entry->calendar} {$entry->title}")
        ->all();

    expect($titles)->toBe($expected);
})->with([
    'an entity id' => ['calendar.sportclub', ['calendar.thuis Training', 'calendar.kind Training', 'calendar.sportclub Sport']],
    'a label, for all of its entities' => ['Kind', ['calendar.thuis Training', 'calendar.kind Sport', 'calendar.sportclub Sport']],
]);

it('lets the next rule match when a rule is for another calendar', function () {
    config(['frame.calendars' => [
        ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
        ['entity' => 'calendar.kind', 'label' => 'Kind', 'colour' => 'green'],
    ]]);

    config(['frame.event_rules' => [
        ['match' => 'verlof', 'calendar' => 'Kind', 'hide' => true],
        ['match' => 'verlof', 'name' => 'Vrij'],
    ]]);

    $day = brussels('2027-01-15')->startOfDay();

    $titles = app(ApplyEventRulesAction::class)
        ->execute(collect([new CalendarEntry('Verlof', $day, $day, calendar: 'calendar.thuis'), new CalendarEntry('Verlof', $day, $day, calendar: 'calendar.kind')]))
        ->map(fn (CalendarEntry $entry) => "{$entry->calendar} {$entry->title}")
        ->all();

    expect($titles)->toBe(['calendar.thuis Vrij']);
});
