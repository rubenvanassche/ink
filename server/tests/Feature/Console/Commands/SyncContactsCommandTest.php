<?php

use App\Models\ContactBirthday;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeICloud;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    config(['frame.contacts.list' => 'Ink', 'frame.contacts.family_list' => 'Ink Gezin']);

    $this->iCloud = new FakeICloud;
    $this->iCloud->groups = [FakeICloud::group('Ink', ['OMA']), FakeICloud::group('Ink Gezin', ['LOTTE'])];
    $this->iCloud->cards = [
        FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-20'),
        FakeICloud::card('LOTTE', 'Lotte Janssens', 'Janssens;Lotte;;;', '2016-06-12'),
    ];
});

it('syncs every account, goes on when one fails and fails at the end, never naming anyone', function () {
    config(['services.icloud.accounts' => [
        ['number' => 1, 'username' => 'person1@example.com', 'app_password' => 'abcd-efgh-ijkl-mno1'],
        ['number' => 2, 'username' => 'person2@example.com', 'app_password' => null],
    ]]);

    $this->iCloud->fake();

    $this->artisan('sync-contacts')
        ->expectsOutput('Syncing account 1...')
        ->expectsOutput('  Stored 2 birthdays.')
        ->expectsOutput('Syncing account 2...')
        ->expectsOutput('  ICLOUD_2_USERNAME and ICLOUD_2_APP_PASSWORD must both be set in the environment. The stored birthdays stay.')
        ->doesntExpectOutputToContain('Maria')
        ->doesntExpectOutputToContain('person1@example.com')
        ->assertFailed();

    expect(ContactBirthday::query()->count())->toBe(2);
});

it('says that no account is set, and asks nothing', function () {
    $this->artisan('sync-contacts')
        ->expectsOutputToContain('No iCloud account is set')
        ->assertSuccessful();
});

it('runs every night at 04:00 local time', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'sync-contacts'));

    $this->travelTo(brussels('2026-12-10 04:00'));

    expect($event->isDue(app()))->toBeTrue();

    $this->travelTo(brussels('2026-12-10 03:00'));

    expect($event->isDue(app()))->toBeFalse();
});
