<?php

use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 20]]);
});

it('lists the calendar entities with the legend entry they feed', function () {
    config(['frame.calendars' => [
        ['entity' => 'calendar.thuis', 'label' => 'Thuis', 'colour' => 'black'],
        ['entity' => ['calendar.kind', 'calendar.sport'], 'label' => 'Kind', 'colour' => 'green'],
    ]]);

    Http::fake(['ha.test:8123/api/calendars' => Http::response([
        ['entity_id' => 'calendar.thuis', 'name' => 'Thuis'],
        ['entity_id' => 'calendar.sport', 'name' => 'Sportclub'],
        ['entity_id' => 'calendar.feestdagen', 'name' => 'Feestdagen'],
    ])]);

    $this->artisan('list-home-assistant-calendars')
        ->expectsTable(['Entity', 'Name', 'In config.yaml as'], [
            ['calendar.thuis', 'Thuis', 'Thuis'],
            ['calendar.sport', 'Sportclub', 'Kind'],
            ['calendar.feestdagen', 'Feestdagen', ''],
        ])
        ->expectsOutput('Home Assistant has 3 calendars.')
        ->assertSuccessful();
});

it('explains why Home Assistant cannot answer', function () {
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('list-home-assistant-calendars')
        ->expectsOutputToContain('Home Assistant refused the access token (HTTP 401).')
        ->assertFailed();
});
