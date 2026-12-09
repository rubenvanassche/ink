<?php

use App\Calendar\Actions\RefreshCalendarAction;
use App\HomeAssistant\HomeAssistantException;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 20]]);
});

function timedAnswer(string $title, string $start, string $end, ?string $uid = null): array
{
    return array_filter([
        'summary' => $title,
        'start' => ['dateTime' => $start],
        'end' => ['dateTime' => $end],
        'uid' => $uid,
    ]);
}

function allDayAnswer(string $title, string $start, string $end): array
{
    return ['summary' => $title, 'start' => ['date' => $start], 'end' => ['date' => $end]];
}

/** @return array<int, string> */
function storedTitles(string $entity = 'calendar.thuis'): array
{
    return CalendarEvent::query()
        ->whereRelation('calendar', 'entity_id', $entity)
        ->orderBy('title')
        ->pluck('title')
        ->all();
}

it('stores the events of a calendar for the refresh range', function () {
    Http::fake(['ha.test:8123/api/calendars/calendar.thuis*' => Http::response([
        timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00'),
        allDayAnswer('Kerstvakantie', '2026-12-19', '2027-01-04'),
    ])]);

    $stored = app(RefreshCalendarAction::class)->execute('calendar.thuis', brussels('2026-12-08 15:20'));

    expect($stored)->toBe(2)
        ->and(storedTitles())->toBe(['Kapper', 'Kerstvakantie']);

    $timed = CalendarEvent::query()->where('title', 'Kapper')->sole();
    $allDay = CalendarEvent::query()->where('title', 'Kerstvakantie')->sole();

    expect($timed->all_day)->toBeFalse()
        ->and($timed->starts_at->format('Y-m-d H:i'))->toBe('2026-12-10 09:00')
        ->and($allDay->all_day)->toBeTrue()
        ->and($allDay->starts_on->format('Y-m-d'))->toBe('2026-12-19')
        ->and($allDay->ends_on->format('Y-m-d'))->toBe('2027-01-04');

    $calendar = Calendar::query()->sole();

    expect($calendar->entity_id)->toBe('calendar.thuis')
        ->and($calendar->refreshed_at->toIso8601String())->toBe('2026-12-08T14:20:00+00:00')
        ->and($calendar->refreshed_from->setTimezone('Europe/Brussels')->format('Y-m-d H:i'))->toBe('2026-11-30 00:00')
        ->and($calendar->refreshed_until->setTimezone('Europe/Brussels')->format('Y-m-d H:i'))->toBe('2027-06-07 00:00')
        ->and($calendar->error)->toBeNull();

    Http::assertSent(function (Request $request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query === ['start' => '2026-11-29T23:00:00+00:00', 'end' => '2027-06-06T22:00:00+00:00'];
    });
});

it('replaces the events in the range on every refresh, without duplicates', function () {
    Http::fake(['*' => Http::sequence()
        ->push([
            timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00'),
            timedAnswer('Tandarts', '2026-12-11T10:00:00+01:00', '2026-12-11T11:00:00+01:00', 'tandarts'),
        ])
        ->push([
            timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00'),
            timedAnswer('Tandarts (verzet)', '2026-12-11T10:00:00+01:00', '2026-12-11T11:00:00+01:00', 'tandarts'),
            timedAnswer('Zwemles', '2026-12-12T10:00:00+01:00', '2026-12-12T11:00:00+01:00'),
        ])
        ->push([
            timedAnswer('Zwemles', '2026-12-12T10:00:00+01:00', '2026-12-12T11:00:00+01:00'),
        ]),
    ]);

    $refresh = app(RefreshCalendarAction::class);

    $refresh->execute('calendar.thuis', brussels('2026-12-08 15:00'));
    $refresh->execute('calendar.thuis', brussels('2026-12-08 15:15'));

    expect(storedTitles())->toBe(['Kapper', 'Tandarts (verzet)', 'Zwemles']);

    $refresh->execute('calendar.thuis', brussels('2026-12-08 15:30'));

    expect(storedTitles())->toBe(['Zwemles']);
});

it('stores an event that appears twice in one answer once', function () {
    Http::fake(['*' => Http::response([
        timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00'),
        timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00'),
    ])]);

    expect(app(RefreshCalendarAction::class)->execute('calendar.thuis', brussels('2026-12-08 15:00')))->toBe(1)
        ->and(storedTitles())->toBe(['Kapper']);
});

it('stores every occurrence of a repeating event', function () {
    Http::fake(['*' => Http::response([
        [...timedAnswer('Poetsvrouw', '2026-12-09T09:00:00+01:00', '2026-12-09T12:00:00+01:00', 'poets'), 'recurrence_id' => '20261209T080000Z'],
        [...timedAnswer('Poetsvrouw', '2026-12-16T09:00:00+01:00', '2026-12-16T12:00:00+01:00', 'poets'), 'recurrence_id' => '20261216T080000Z'],
        timedAnswer('Poetsvrouw', '2026-12-23T09:00:00+01:00', '2026-12-23T12:00:00+01:00', 'poets'),
    ])]);

    expect(app(RefreshCalendarAction::class)->execute('calendar.thuis', brussels('2026-12-08 15:00')))->toBe(3);
});

it('keeps the events before the range and of other calendars', function () {
    Http::fake([
        '*/calendar.thuis*' => Http::sequence()
            ->push([timedAnswer('Oud', '2026-12-01T10:00:00+01:00', '2026-12-01T11:00:00+01:00')])
            ->push([]),
        '*/calendar.papa*' => Http::response([allDayAnswer('Verlof', '2027-01-04', '2027-01-05')]),
    ]);

    $refresh = app(RefreshCalendarAction::class);

    $refresh->execute('calendar.thuis', brussels('2026-12-01 09:00'));
    $refresh->execute('calendar.papa', brussels('2026-12-01 09:00'));
    $refresh->execute('calendar.thuis', brussels('2026-12-15 09:00'));

    expect(storedTitles())->toBe(['Oud'])
        ->and(storedTitles('calendar.papa'))->toBe(['Verlof']);
});

it('keeps the last good copy and the error when Home Assistant fails', function () {
    Http::fake(['*' => Http::sequence()
        ->push([timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00')])
        ->pushFailedConnection(),
    ]);

    $refresh = app(RefreshCalendarAction::class);

    $refresh->execute('calendar.thuis', brussels('2026-12-08 15:00'));

    expect(fn () => $refresh->execute('calendar.thuis', brussels('2026-12-08 15:15')))
        ->toThrow(HomeAssistantException::class, 'cannot be reached');

    $calendar = Calendar::query()->sole();

    expect(storedTitles())->toBe(['Kapper'])
        ->and($calendar->refreshed_at->toIso8601String())->toBe('2026-12-08T14:00:00+00:00')
        ->and($calendar->failed_at->toIso8601String())->toBe('2026-12-08T14:15:00+00:00')
        ->and($calendar->error)->toStartWith('Home Assistant at http://ha.test:8123 cannot be reached');
});

it('keeps the last error after a later success', function () {
    Http::fake(['*' => Http::sequence()->push('', 401)->push([])]);

    $refresh = app(RefreshCalendarAction::class);

    expect(fn () => $refresh->execute('calendar.thuis', brussels('2026-12-08 15:00')))->toThrow(HomeAssistantException::class);

    $refresh->execute('calendar.thuis', brussels('2026-12-08 15:15'));

    $calendar = Calendar::query()->sole();

    expect($calendar->refreshed_at->toIso8601String())->toBe('2026-12-08T14:15:00+00:00')
        ->and($calendar->failed_at->toIso8601String())->toBe('2026-12-08T14:00:00+00:00')
        ->and($calendar->error)->toStartWith('Home Assistant refused the access token');
});

it('swaps the old events for the new ones in one transaction, so a reader never sees an empty calendar', function () {
    Http::fake(['*' => Http::response([timedAnswer('Kapper', '2026-12-10T10:00:00+01:00', '2026-12-10T11:00:00+01:00')])]);

    $levels = [];

    DB::listen(function ($query) use (&$levels) {
        if (preg_match('/^(delete from|insert into) "calendar_events"/', $query->sql, $match) === 1) {
            $levels[$match[1]] = DB::transactionLevel();
        }
    });

    $outside = DB::transactionLevel();

    app(RefreshCalendarAction::class)->execute('calendar.thuis', brussels('2026-12-08 15:00'));

    expect($levels)->toBe(['delete from' => $outside + 1, 'insert into' => $outside + 1]);
});

it('records an error without a token', function () {
    config(['services.home_assistant.token' => null]);

    expect(fn () => app(RefreshCalendarAction::class)->execute('calendar.thuis', brussels('2026-12-08 15:00')))
        ->toThrow(HomeAssistantException::class, 'HOME_ASSISTANT_TOKEN is not set.');

    expect(Calendar::query()->sole()->error)->toStartWith('HOME_ASSISTANT_TOKEN is not set.');

    Http::assertNothingSent();
});

it('keeps the occurrences of a series apart and events without a uid by their title', function () {
    Http::fake(['*' => Http::response([
        ['start' => ['date' => '2026-12-14'], 'end' => ['date' => '2026-12-15'], 'summary' => 'Ouderschapsverlof', 'description' => null, 'location' => null, 'uid' => 'series', 'recurrence_id' => '2026-12-14', 'rrule' => null, 'status' => null],
        ['start' => ['date' => '2026-12-28'], 'end' => ['date' => '2026-12-29'], 'summary' => 'Ouderschapsverlof', 'description' => null, 'location' => null, 'uid' => 'series', 'recurrence_id' => '2026-12-28', 'rrule' => null, 'status' => null],
        ['start' => ['date' => '2026-12-15'], 'end' => ['date' => '2026-12-16'], 'summary' => 'PMD', 'description' => null, 'location' => null, 'uid' => null, 'recurrence_id' => null, 'rrule' => null, 'status' => null],
        ['start' => ['date' => '2026-12-15'], 'end' => ['date' => '2026-12-16'], 'summary' => 'Papier', 'description' => null, 'location' => null, 'uid' => null, 'recurrence_id' => null, 'rrule' => null, 'status' => null],
    ])]);

    expect(app(RefreshCalendarAction::class)->execute('calendar.thuis', brussels('2026-12-08 15:00')))->toBe(4);
});
