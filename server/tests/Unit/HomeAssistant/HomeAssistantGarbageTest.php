<?php

use App\Garbage\GarbageCollection;
use App\HomeAssistant\HomeAssistantGarbage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The answer has the shape Home Assistant 2026.12.1 gave for the calendar of the afvalbeheer
 * integration (RecycleApp); the dates are invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5],
        'frame.garbage.entity' => 'calendar.afval',
    ]);
});

function garbageEvent(string $date, string $summary): array
{
    return ['start' => ['date' => $date], 'end' => ['date' => brussels($date)->addDay()->format('Y-m-d')], 'summary' => $summary, 'description' => '', 'location' => '', 'uid' => null, 'recurrence_id' => null, 'rrule' => null];
}

it('reads one collection per waste type and day for the next 15 days', function () {
    Http::fake(['*' => [
        garbageEvent('2027-03-09', 'GFT'),
        garbageEvent('2027-03-09', 'PMD'),
        garbageEvent('2027-03-16', 'Papier'),
    ]]);

    $schedule = app(HomeAssistantGarbage::class)->schedule(brussels('2027-03-08 15:00'));

    expect(collect($schedule->collections)->map(fn (GarbageCollection $collection) => "{$collection->date} {$collection->type}")->all())
        ->toBe(['2027-03-09 GFT', '2027-03-09 PMD', '2027-03-16 Papier']);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://ha.test:8123/api/calendars/calendar.afval?')
        && $request['start'] === '2027-03-07T23:00:00+00:00'
        && $request['end'] === '2027-03-22T23:00:00+00:00');
});

it('names an unknown calendar', function () {
    Http::fake(['*' => Http::response('', 400)]);

    $garbage = app(HomeAssistantGarbage::class);

    expect($garbage->fresh())->toBeNull()
        ->and($garbage->stored()->lastError()['message'])->toBe('Home Assistant does not know the calendar calendar.afval (HTTP 400). Check the entity id in config.yaml.');
});
