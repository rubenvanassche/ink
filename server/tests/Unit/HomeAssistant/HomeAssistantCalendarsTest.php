<?php

use App\HomeAssistant\HomeAssistantCalendars;
use App\HomeAssistant\HomeAssistantClient;
use App\HomeAssistant\HomeAssistantEvent;
use App\HomeAssistant\HomeAssistantException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->calendars = new HomeAssistantCalendars(new HomeAssistantClient('http://ha.test:8123', 'secret-token', 20));
});

function fetchEvents(HomeAssistantCalendars $calendars, array $answer): array
{
    Http::fake(['ha.test:8123/api/calendars/calendar.thuis*' => Http::response($answer)]);

    return $calendars->events('calendar.thuis', brussels('2027-01-04'), brussels('2027-07-05'));
}

it('lists the calendar entities by entity id', function () {
    Http::fake(['ha.test:8123/api/calendars' => Http::response([
        ['entity_id' => 'calendar.thuis', 'name' => 'Thuis'],
        ['entity_id' => 'calendar.papa', 'name' => 'Papa'],
    ])]);

    expect($this->calendars->all())->toBe(['calendar.thuis' => 'Thuis', 'calendar.papa' => 'Papa']);
});

it('asks for the events of a calendar in a range, in UTC', function () {
    fetchEvents($this->calendars, []);

    Http::assertSent(function (Request $request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_starts_with($request->url(), 'http://ha.test:8123/api/calendars/calendar.thuis?')
            && $query === ['start' => '2027-01-03T23:00:00+00:00', 'end' => '2027-07-04T22:00:00+00:00'];
    });
});

it('reads a timed event as two moments in UTC', function () {
    $events = fetchEvents($this->calendars, [[
        'summary' => 'Etentje vrienden',
        'start' => ['dateTime' => '2027-01-15T19:00:00+01:00'],
        'end' => ['dateTime' => '2027-01-15T23:00:00+01:00'],
        'description' => null,
        'location' => null,
        'uid' => 'abc@example.com',
    ]]);

    expect($events)->toEqual([new HomeAssistantEvent(
        'Etentje vrienden',
        false,
        CarbonImmutable::parse('2027-01-15 18:00', 'UTC'),
        CarbonImmutable::parse('2027-01-15 22:00', 'UTC'),
        'abc@example.com',
    )]);
});

it('reads an all day event of several days with the day after its last day as the end', function () {
    $events = fetchEvents($this->calendars, [[
        'summary' => 'Krokusvakantie',
        'start' => ['date' => '2027-02-08'],
        'end' => ['date' => '2027-02-15'],
    ]]);

    expect($events[0]->allDay)->toBeTrue()
        ->and($events[0]->start->format('Y-m-d H:i e'))->toBe('2027-02-08 00:00 UTC')
        ->and($events[0]->end->format('Y-m-d'))->toBe('2027-02-15');
});

it('keeps the uid and recurrence id of a repeating event', function () {
    $events = fetchEvents($this->calendars, [
        ['summary' => 'Poetsvrouw', 'start' => ['dateTime' => '2027-01-13T09:00:00+01:00'], 'end' => ['dateTime' => '2027-01-13T12:00:00+01:00'], 'uid' => 'poets', 'recurrence_id' => '20270113T080000Z', 'rrule' => 'FREQ=WEEKLY'],
        ['summary' => 'Poetsvrouw', 'start' => ['dateTime' => '2027-01-20T09:00:00+01:00'], 'end' => ['dateTime' => '2027-01-20T12:00:00+01:00'], 'uid' => 'poets', 'recurrence_id' => '20270120T080000Z', 'rrule' => 'FREQ=WEEKLY'],
    ]);

    expect($events)->toHaveCount(2)
        ->and($events[1]->uid)->toBe('poets')
        ->and($events[1]->recurrenceId)->toBe('20270120T080000Z');
});

it('repairs an end before the start', function () {
    $events = fetchEvents($this->calendars, [
        ['summary' => 'Dag', 'start' => ['date' => '2027-02-08'], 'end' => ['date' => '2027-02-08']],
        ['summary' => 'Moment', 'start' => ['dateTime' => '2027-02-08T10:00:00+01:00'], 'end' => ['dateTime' => '2027-02-08T09:00:00+01:00']],
    ]);

    expect($events[0]->end->format('Y-m-d'))->toBe('2027-02-09')
        ->and($events[1]->end)->toEqual($events[1]->start);
});

it('calls an unknown entity by its name', function (int $status) {
    Http::fake(['*' => Http::response('', $status)]);

    expect(fn () => $this->calendars->events('calendar.weg', brussels('2027-01-04'), brussels('2027-07-05')))
        ->toThrow(HomeAssistantException::class, "Home Assistant does not know the calendar calendar.weg (HTTP {$status}).");
})->with([400, 404]);

it('refuses an answer in another shape', function (mixed $answer, string $problem) {
    expect(fn () => fetchEvents($this->calendars, $answer))
        ->toThrow(HomeAssistantException::class, "Home Assistant gave an unexpected answer for /api/calendars/calendar.thuis: {$problem}");
})->with([
    'not a list' => [['message' => 'hi'], 'expected a list of events.'],
    'no start' => [[['summary' => 'x', 'end' => ['date' => '2027-01-01']]], 'an event has no start or end.'],
    'a broken date' => [[['summary' => 'x', 'start' => ['date' => '2027-13-01'], 'end' => ['date' => '2027-13-02']]], 'an all day event has no valid date.'],
    'a broken moment' => [[['summary' => 'x', 'start' => ['dateTime' => 'later'], 'end' => ['dateTime' => 'later']]], 'a timed event has no valid dateTime.'],
]);

it('reads an answer in the exact shape of Home Assistant 2026.12', function () {
    $events = fetchEvents($this->calendars, [
        ['start' => ['date' => '2027-01-11'], 'end' => ['date' => '2027-01-12'], 'summary' => 'Ouderschapsverlof', 'description' => null, 'location' => null, 'uid' => 'A1B2C3D4-0000-4000-8000-000000000001', 'recurrence_id' => '2027-01-11', 'rrule' => null, 'status' => null],
        ['start' => ['dateTime' => '2027-03-26T19:00:00+01:00'], 'end' => ['dateTime' => '2027-03-29T10:00:00+02:00'], 'summary' => 'Weekendje weg', 'description' => 'Met de fiets', 'location' => 'Aan zee', 'uid' => 'A1B2C3D4-0000-4000-8000-000000000002', 'recurrence_id' => null, 'rrule' => null, 'status' => null],
        ['start' => ['date' => '2027-01-12'], 'end' => ['date' => '2027-01-13'], 'summary' => 'PMD', 'description' => null, 'location' => null, 'uid' => null, 'recurrence_id' => null, 'rrule' => null, 'status' => null],
        ['start' => ['dateTime' => '2027-01-14T03:00:00+01:00'], 'end' => ['dateTime' => '2027-01-14T03:00:00+01:00'], 'summary' => 'Nieuwe aflevering', 'description' => null, 'location' => null, 'uid' => null, 'recurrence_id' => null, 'rrule' => null, 'status' => null],
    ]);

    expect($events)->toEqual([
        new HomeAssistantEvent('Ouderschapsverlof', true, CarbonImmutable::parse('2027-01-11', 'UTC'), CarbonImmutable::parse('2027-01-12', 'UTC'), 'A1B2C3D4-0000-4000-8000-000000000001', '2027-01-11'),
        new HomeAssistantEvent('Weekendje weg', false, CarbonImmutable::parse('2027-03-26 18:00', 'UTC'), CarbonImmutable::parse('2027-03-29 08:00', 'UTC'), 'A1B2C3D4-0000-4000-8000-000000000002'),
        new HomeAssistantEvent('PMD', true, CarbonImmutable::parse('2027-01-12', 'UTC'), CarbonImmutable::parse('2027-01-13', 'UTC')),
        new HomeAssistantEvent('Nieuwe aflevering', false, CarbonImmutable::parse('2027-01-14 02:00', 'UTC'), CarbonImmutable::parse('2027-01-14 02:00', 'UTC')),
    ]);
});
