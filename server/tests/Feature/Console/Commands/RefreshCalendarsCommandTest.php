<?php

use App\Models\Calendar;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 20]]);

    config(['frame.calendars' => [
        ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
        ['entity' => 'calendar.papa', 'label' => 'Papa', 'colour' => 'blue'],
    ]]);

    $this->travelTo(brussels('2026-12-08 15:00'));
});

it('refreshes every calendar of config.yaml and reports each one', function () {
    Http::fake([
        '*/calendar.thuis*' => Http::response([['summary' => 'Kapper', 'start' => ['date' => '2026-12-10'], 'end' => ['date' => '2026-12-11']]]),
        '*/calendar.papa*' => Http::response([]),
    ]);

    $this->artisan('refresh-calendars')
        ->expectsOutput('Refreshing 2 calendars from 2026-11-30 to 2027-06-07...')
        ->expectsOutput('Refreshing calendar.thuis...')
        ->expectsOutput('  Stored 1 event.')
        ->expectsOutput('Refreshing calendar.papa...')
        ->expectsOutput('  Stored 0 events.')
        ->expectsOutput('All calendars are up to date.')
        ->assertSuccessful();

    expect(Calendar::query()->orderBy('id')->pluck('entity_id')->all())->toBe(['calendar.thuis', 'calendar.papa']);
});

it('goes on with the other calendars when one fails, and fails at the end', function () {
    Http::fake([
        '*/calendar.thuis*' => Http::response('', 400),
        '*/calendar.papa*' => Http::response([]),
    ]);

    $this->artisan('refresh-calendars')
        ->expectsOutputToContain('Home Assistant does not know the calendar calendar.thuis (HTTP 400).')
        ->expectsOutput('  Stored 0 events.')
        ->expectsOutput('1 of 2 calendars failed.')
        ->assertFailed();
});

it('says when there is nothing to refresh', function () {
    config(['frame.calendars' => []]);

    $this->artisan('refresh-calendars')
        ->expectsOutput('config.yaml lists no calendars, so there is nothing to refresh.')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('runs every 15 minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'refresh-calendars'));

    expect($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('refreshes every entity of a calendar with several entities', function () {
    config(['frame.calendars' => [
        ['entity' => ['calendar.kind', 'calendar.sportclub'], 'label' => 'Kind', 'colour' => 'green'],
    ]]);

    Http::fake(['*' => Http::response([])]);

    $this->artisan('refresh-calendars')
        ->expectsOutput('Refreshing 2 calendars from 2026-11-30 to 2027-06-07...')
        ->expectsOutput('Refreshing calendar.kind...')
        ->expectsOutput('Refreshing calendar.sportclub...')
        ->assertSuccessful();

    expect(Calendar::query()->orderBy('id')->pluck('entity_id')->all())->toBe(['calendar.kind', 'calendar.sportclub']);
});
