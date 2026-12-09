<?php

use App\Garbage\Actions\GatherGarbageAction;
use App\Garbage\GarbageCollection;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The answers have the shape Home Assistant 2026.12.1 gave for the calendar of the afvalbeheer
 * integration (RecycleApp); the dates and the entity name are invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5],
        'frame.garbage.entity' => 'calendar.afval',
    ]);

    $this->travelTo(brussels('2027-03-08 14:55'));
});

function garbageEvent(string $date, string $summary): array
{
    $next = brussels($date)->addDay()->format('Y-m-d');

    return ['start' => ['date' => $date], 'end' => ['date' => $next], 'summary' => $summary, 'description' => '', 'location' => '', 'uid' => null, 'recurrence_id' => null, 'rrule' => null];
}

function fakeGarbageCalendar(bool $thenFail = false): void
{
    $sequence = Http::fakeSequence('*')->push([
        garbageEvent('2027-03-09', 'GFT'),
        garbageEvent('2027-03-09', 'Restafval'),
        garbageEvent('2027-03-09', 'PMD'),
        garbageEvent('2027-03-16', 'Papier, Glas'),
        garbageEvent('2027-03-16', 'Papier'),
        ['start' => ['dateTime' => '2027-03-20T07:00:00+01:00'], 'end' => ['dateTime' => '2027-03-20T08:00:00+01:00'], 'summary' => 'Grofvuil', 'description' => null, 'location' => null, 'uid' => null, 'recurrence_id' => null, 'rrule' => null],
    ]);

    $thenFail ? $sequence->push('', 400) : $sequence->dontFailWhenEmpty();
}

it('reads one collection per waste type and day for the next two weeks and keeps them', function () {
    fakeGarbageCalendar();

    $schedule = app(GatherGarbageAction::class)->execute(brussels('2027-03-08 15:00'), refresh: true);

    expect(collect($schedule->collections)->map(fn (GarbageCollection $collection) => "{$collection->date} {$collection->type}")->all())->toBe([
        '2027-03-09 GFT',
        '2027-03-09 Restafval',
        '2027-03-09 PMD',
        '2027-03-16 Papier',
        '2027-03-16 Glas',
        '2027-03-20 Grofvuil',
    ])
        ->and(app(GatherGarbageAction::class)->stored()->entity)->toBe('calendar.afval')
        ->and(app(GatherGarbageAction::class)->lastError())->toBeNull();

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://ha.test:8123/api/calendars/calendar.afval?')
        && $request['start'] === '2027-03-07T23:00:00+00:00'
        && $request['end'] === '2027-03-22T23:00:00+00:00');
});

it('asks at most once an hour', function () {
    fakeGarbageCalendar();

    app(GatherGarbageAction::class)->execute(brussels('2027-03-08 15:00'), refresh: true);

    $this->travel(59)->minutes();
    app(GatherGarbageAction::class)->execute(brussels('2027-03-08 16:00'), refresh: true);

    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    app(GatherGarbageAction::class)->execute(brussels('2027-03-08 16:00'), refresh: true);

    Http::assertSentCount(2);
});

it('keeps the last collections for two days when Home Assistant fails, and says why', function () {
    fakeGarbageCalendar(thenFail: true);

    app(GatherGarbageAction::class)->execute(brussels('2027-03-08 15:00'), refresh: true);

    $this->travelTo(brussels('2027-03-10 14:00'));

    expect(app(GatherGarbageAction::class)->execute(brussels('2027-03-10 14:00'), refresh: true))->not->toBeNull()
        ->and(app(GatherGarbageAction::class)->lastError()['message'])->toBe('Home Assistant does not know the calendar calendar.afval (HTTP 400). Check the entity id in config.yaml against the list of calendars on the preview index.')
        ->and(app(GatherGarbageAction::class)->execute(brussels('2027-03-10 15:00')))->toBeNull();
});

it('says what is missing without an entity', function () {
    config(['frame.garbage.entity' => null]);

    expect(app(GatherGarbageAction::class)->execute(brussels('2027-03-08 15:00'), refresh: true))->toBeNull()
        ->and(app(GatherGarbageAction::class)->lastError()['message'])->toBe('garbage.entity is not set in config.yaml, so Afval does not appear.');

    Http::assertNothingSent();
});
