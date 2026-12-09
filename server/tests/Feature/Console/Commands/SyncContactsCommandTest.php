<?php

use App\Models\ContactAccount;
use App\Models\ContactBirthday;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeICloud;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    config(['frame.contacts.list' => 'Ink', 'frame.contacts.family_list' => 'Ink Gezin']);

    $this->travelTo(brussels('2026-12-10 04:00'));

    $this->iCloud = new FakeICloud;
    $this->iCloud->groups = [FakeICloud::group('Ink', ['OMA', 'JAN', 'ZONDER']), FakeICloud::group('Ink Gezin', ['LOTTE'])];
    $this->iCloud->cards = [
        FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-20'),
        FakeICloud::card('JAN', 'Jan Peeters', 'Peeters;Jan;;;', ';X-APPLE-OMIT-YEAR=1604:1604-02-18'),
        FakeICloud::card('LOTTE', 'Lotte Janssens', 'Janssens;Lotte;;;', '2016-06-12'),
        FakeICloud::card('ANDER', 'Tom Wouters', 'Wouters;Tom;;;', '1979-10-03'),
    ];
});

it('syncs the account and reports the numbers without names', function () {
    iCloudAccounts(1);

    $this->iCloud->fake();

    $this->artisan('sync-contacts')
        ->expectsOutput('Syncing account 1...')
        ->expectsOutput('  4 contacts with a birthday.')
        ->expectsOutput('  List "Ink": 3 members, 2 with a birthday.')
        ->expectsOutput('  List "Ink Gezin": 1 member, 1 with a birthday.')
        ->expectsOutput('  Stored 3 birthdays.')
        ->expectsOutput('The account is up to date.')
        ->doesntExpectOutputToContain('Maria')
        ->doesntExpectOutputToContain('Lotte')
        ->doesntExpectOutputToContain('person1@example.com')
        ->assertSuccessful();

    expect(ContactBirthday::query()->count())->toBe(3);
});

it('names the stored birthdays with -v', function () {
    iCloudAccounts(1);

    $this->iCloud->fake();

    $this->artisan('sync-contacts', ['-v' => true])
        ->expectsOutput('    1950-01-20 Maria Claes (first name Maria)')
        ->expectsOutput('    02-18 Jan Peeters (first name Jan)')
        ->expectsOutput('    2016-06-12 Lotte Janssens (first name Lotte), family')
        ->assertSuccessful();
});

it('says when nothing changed', function () {
    iCloudAccounts(1);

    $this->iCloud->fake();

    $this->artisan('sync-contacts')->assertSuccessful();

    $this->artisan('sync-contacts')
        ->expectsOutput('  Nothing changed since the last sync, the 3 stored birthdays stay.')
        ->assertSuccessful();
});

it('reads several accounts, goes on when one fails and fails at the end', function () {
    iCloudAccounts(1, 2);

    Http::fake(fn (Request $request) => $request->header('Authorization')[0] === 'Basic '.base64_encode('person1@example.com:abcd-efgh-ijkl-mno1')
        ? Http::response('', 401)
        : null);

    $this->iCloud->fake();

    $this->artisan('sync-contacts')
        ->expectsOutput('Syncing account 1...')
        ->expectsOutputToContain('iCloud refused the app-specific password (HTTP 401). It may have been revoked, or the Apple ID is wrong. Make a new app-specific password at account.apple.com and set ICLOUD_1_APP_PASSWORD. The stored birthdays stay.')
        ->expectsOutput('Syncing account 2...')
        ->expectsOutput('  Stored 3 birthdays.')
        ->expectsOutput('1 of 2 accounts failed.')
        ->assertFailed();

    expect(ContactAccount::query()->where('number', 1)->sole()->error)->toStartWith('iCloud refused the app-specific password')
        ->and(ContactAccount::query()->where('number', 2)->sole()->birthdays()->count())->toBe(3);
});

it('warns about a missing list and a birthday it cannot read', function () {
    iCloudAccounts(1);

    config(['frame.contacts.family_list' => 'Gezin']);

    $this->iCloud->cards[] = FakeICloud::card('ZONDER', 'Raf Raar', 'Raar;Raf;;;', ':ooit');
    $this->iCloud->fake();

    $this->artisan('sync-contacts')
        ->expectsOutput('  This account has no list named "Gezin".')
        ->expectsOutput('  Skipped 1 birthday in a form that cannot be read, see the log.')
        ->expectsOutput('  Stored 2 birthdays.')
        ->assertSuccessful();
});

it('says that no account is set, and asks nothing', function () {
    Http::fake();

    $this->artisan('sync-contacts')
        ->expectsOutput('No iCloud account is set (ICLOUD_1_USERNAME and ICLOUD_1_APP_PASSWORD), so the birthdays come from config.yaml only.')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('forgets the birthdays of an account that left the environment', function () {
    iCloudAccounts(2);

    storeContactBirthday(1, 'Jan Peeters', '02-18');

    $this->iCloud->fake();

    $this->artisan('sync-contacts')
        ->expectsOutput('Forgot the stored birthdays of 1 account no longer in the environment.')
        ->assertSuccessful();

    expect(ContactAccount::query()->pluck('number')->all())->toBe([2]);
});

it('runs every night at 04:00 local time', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'sync-contacts'));

    expect($event)->not->toBeNull();

    $this->travelTo(brussels('2026-12-10 04:00'));

    expect($event->filtersPass(app()))->toBeTrue();

    $this->travelTo(brussels('2026-12-10 03:00'));

    expect($event->filtersPass(app()))->toBeFalse();
});
