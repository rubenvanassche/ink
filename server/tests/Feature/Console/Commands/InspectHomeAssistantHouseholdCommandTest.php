<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/*
 * The answers have the shape Home Assistant 2026.12.1 gave with the Bring!, CalDAV and
 * afvalbeheer integrations and the companion app; names and contents are invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 20]]);

    $this->travelTo(brussels('2027-03-16 15:00'));

    $this->inventory = storage_path('app/home-assistant/household-inventory-20270316-140000.json');

    $this->beforeApplicationDestroyed(fn () => File::delete($this->inventory));
});

function fakeHouseholdAnswers(): void
{
    Http::fake(fn (Request $request) => match (true) {
        str_ends_with($request->url(), '/api/config') => Http::response(['version' => '2026.12.1', 'time_zone' => 'Europe/Brussels']),
        str_ends_with($request->url(), '/api/services') => Http::response([
            ['domain' => 'light', 'services' => ['turn_on' => []]],
            ['domain' => 'todo', 'services' => ['get_items' => ['response' => ['optional' => false]], 'add_item' => []]],
            ['domain' => 'notify', 'services' => ['send_message' => [], 'persistent_notification' => [], 'mobile_app_telefoon' => ['name' => 'Send a notification via mobile_app_telefoon']]],
        ]),
        str_ends_with($request->url(), '/api/states') => Http::response([
            ['entity_id' => 'todo.boodschappen', 'state' => '2', 'attributes' => ['friendly_name' => 'Boodschappen', 'supported_features' => 71]],
            ['entity_id' => 'calendar.afval', 'state' => 'off', 'attributes' => ['message' => 'PMD', 'all_day' => true, 'start_time' => '2027-03-23 00:00:00', 'friendly_name' => 'Afval']],
            ['entity_id' => 'sensor.pmd', 'state' => 'Tuesday, 23 Mar', 'attributes' => ['Wastecollector' => 'recycleapp', 'Sort_date' => 20270323, 'Days_until' => 7, 'friendly_name' => 'Afval pmd']],
            ['entity_id' => 'sensor.wasmachine', 'state' => 'idle', 'attributes' => ['friendly_name' => 'Wasmachine']],
            ['entity_id' => 'light.keuken', 'state' => 'on', 'attributes' => ['friendly_name' => 'Keuken']],
        ]),
        str_ends_with($request->url(), '/api/template') => Http::response('{"todo.boodschappen": "bring", "calendar.afval": "afvalbeheer", "sensor.pmd": "afvalbeheer"}'),
        str_contains($request->url(), '/api/services/todo/get_items') => Http::response(['changed_states' => [], 'service_response' => ['todo.boodschappen' => ['items' => [
            ['uid' => '1', 'summary' => 'Kokosmelk', 'status' => 'needs_action', 'description' => ''],
            ['uid' => '2', 'summary' => 'Koriander', 'status' => 'needs_action', 'description' => ''],
            ['uid' => '3', 'summary' => 'Bakpapier', 'status' => 'completed', 'description' => ''],
        ]]]]),
        str_contains($request->url(), '/api/services/calendar/get_events') => Http::response(['changed_states' => [], 'service_response' => ['calendar.afval' => ['events' => [
            ['start' => '2027-03-23', 'end' => '2027-03-24', 'summary' => 'PMD'],
        ]]]]),
    });
}

it('lists the lists with counts, the garbage entities and the notify services, and writes the raw answers', function () {
    fakeHouseholdAnswers();

    $this->artisan('inspect-home-assistant-household')
        ->expectsOutput('Home Assistant 2026.12.1')
        ->expectsTable(['Entity', 'Integration', 'Name', 'State', 'Open items', 'Completed items'], [
            ['todo.boodschappen', 'bring', 'Boodschappen', '2', '2', '1'],
        ])
        ->doesntExpectOutputToContain('Kokosmelk')
        ->expectsOutput('calendar.afval: 1 events in the next 21 days, keys start, end, summary')
        ->expectsOutput('  2027-03-23 to 2027-03-24: PMD')
        ->expectsOutput('  notify.mobile_app_telefoon')
        ->assertSuccessful();

    $inventory = json_decode(File::get($this->inventory), true);

    expect(array_column($inventory['garbage_entities'], 'entity_id'))->toBe(['calendar.afval', 'sensor.pmd'])
        ->and($inventory['notify_services'])->toBe(['send_message', 'persistent_notification', 'mobile_app_telefoon'])
        ->and($inventory['todo_lists'][0]['items'])->toHaveCount(3)
        ->and(File::get($this->inventory))->not->toContain('secret-token');

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/api/services/notify/'));
});

it('prints the items with -v', function () {
    fakeHouseholdAnswers();

    $this->artisan('inspect-home-assistant-household', ['-v' => true])
        ->expectsOutput('todo.boodschappen: [needs_action] Kokosmelk')
        ->expectsOutput('todo.boodschappen: [completed] Bakpapier')
        ->assertSuccessful();
});

it('says what failed, without the token', function () {
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('inspect-home-assistant-household')
        ->expectsOutput('Home Assistant refused the access token (HTTP 401). Make a new long lived access token and set HOME_ASSISTANT_TOKEN.')
        ->doesntExpectOutputToContain('secret-token')
        ->assertFailed();
});
