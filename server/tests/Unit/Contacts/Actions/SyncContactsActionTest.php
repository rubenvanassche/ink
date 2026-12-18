<?php

use App\Contacts\Actions\SyncContactsAction;
use App\Contacts\ContactsException;
use App\Models\ContactBirthday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeICloud;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    $this->travelTo(brussels('2026-12-10 04:00'));

    config(['frame.contacts.list' => 'Ink', 'frame.contacts.family_list' => 'Ink Gezin']);

    $this->account = ['number' => 1, 'username' => 'person1@example.com', 'app_password' => 'abcd-efgh-ijkl-mnop'];

    $this->iCloud = new FakeICloud;
    $this->iCloud->groups = [
        FakeICloud::group('Ink', ['OMA', 'JAN', 'GEEN-DATUM', 'RAAR', 'BEDRIJF']),
        FakeICloud::group('Ink Gezin', ['LOTTE']),
        FakeICloud::group('Collega\'s', ['COLLEGA']),
    ];
    $this->iCloud->cards = [
        FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-20'),
        FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-20'),
        FakeICloud::card('JAN', 'Jan Peeters', 'Peeters;Jan;;;', ';X-APPLE-OMIT-YEAR=1604:1604-02-18'),
        FakeICloud::card('LOTTE', 'Lotte Janssens', 'Janssens;Lotte;;;', '2016-06-12'),
        FakeICloud::card('COLLEGA', 'Tom Wouters', 'Wouters;Tom;;;', '1979-10-03'),
        FakeICloud::card('RAAR', 'Raf Raar', 'Raar;Raf;;;', ':17/05/1980'),
        FakeICloud::card('BEDRIJF', 'Bakkerij Smet', ';;;;', ':--0312', 'X-ABSHOWAS:COMPANY'),
    ];
});

/** @return array<int, array<string, mixed>> */
function storedContacts(): array
{
    return ContactBirthday::query()
        ->orderBy('month')
        ->get()
        ->map(fn (ContactBirthday $birthday) => $birthday->only(['account', 'first_name', 'full_name', 'month', 'day', 'year', 'family']))
        ->all();
}

it('stores the birthdays of the members of the two lists, and only what the frame needs', function () {
    $this->iCloud->fake();

    expect(app(SyncContactsAction::class)->execute($this->account))->toBe(4)
        ->and(storedContacts())->toBe([
            ['account' => 1, 'first_name' => 'Maria', 'full_name' => 'Maria Claes', 'month' => 1, 'day' => 20, 'year' => 1950, 'family' => false],
            ['account' => 1, 'first_name' => 'Jan', 'full_name' => 'Jan Peeters', 'month' => 2, 'day' => 18, 'year' => null, 'family' => false],
            ['account' => 1, 'first_name' => 'Bakkerij Smet', 'full_name' => 'Bakkerij Smet', 'month' => 3, 'day' => 12, 'year' => null, 'family' => false],
            ['account' => 1, 'first_name' => 'Lotte', 'full_name' => 'Lotte Janssens', 'month' => 6, 'day' => 12, 'year' => 2016, 'family' => true],
        ])
        ->and($this->iCloud->asked)->toBe(['root', 'principal', 'home', 'groups', 'cards'])
        ->and(app(SyncContactsAction::class)->status(1))->toBe(['synced_at' => '2026-12-10T03:00:00+00:00', 'error' => null, 'failed_at' => null]);

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('person1@example.com:abcd-efgh-ijkl-mnop')));
    Http::assertSent(fn ($request) => $request->url() === 'https://p42-contacts.icloud.com/123456/carddavhome/' && $request->header('Depth') === ['1']);
});

it('finds a list without regard to case and works with only one of the lists', function () {
    config(['frame.contacts.list' => 'INK', 'frame.contacts.family_list' => 'Gezin']);

    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account);

    expect(collect(storedContacts())->pluck('first_name')->all())->toBe(['Maria', 'Jan', 'Bakkerij Smet']);
});

it('keeps the stored birthdays and the error when iCloud fails', function (array $fail, string $error) {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account);

    $this->iCloud->fail = $fail;

    $this->travel(1)->day();

    expect(fn () => app(SyncContactsAction::class)->execute($this->account))->toThrow(ContactsException::class, $error);

    expect(ContactBirthday::query()->count())->toBe(4)
        ->and(app(SyncContactsAction::class)->status(1))->toBe(['synced_at' => '2026-12-10T03:00:00+00:00', 'error' => $error, 'failed_at' => '2026-12-11T03:00:00+00:00']);
})->with([
    'a refused password' => [['root' => 401], 'iCloud refused the app-specific password (HTTP 401). It may have been revoked, or the Apple ID is wrong. Make a new app-specific password at account.apple.com.'],
    'a server error' => [['cards' => 503], 'iCloud answered HTTP 503 instead of the expected contacts.'],
]);

it('fails without touching the stored birthdays when no list of config.yaml exists', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account);

    config(['frame.contacts.list' => 'Inkt', 'frame.contacts.family_list' => 'Inkt Gezin']);

    expect(fn () => app(SyncContactsAction::class)->execute($this->account))
        ->toThrow(ContactsException::class, 'This account has no list named "Inkt" or "Inkt Gezin".');

    expect(ContactBirthday::query()->count())->toBe(4);
});

it('asks nothing without a password or without list names', function () {
    $this->iCloud->fake();

    expect(fn () => app(SyncContactsAction::class)->execute(['number' => 2, 'username' => 'person2@example.com', 'app_password' => null]))
        ->toThrow(ContactsException::class, 'ICLOUD_2_USERNAME and ICLOUD_2_APP_PASSWORD must both be set in the environment.');

    config(['frame.contacts.list' => null, 'frame.contacts.family_list' => ' ']);

    expect(fn () => app(SyncContactsAction::class)->execute($this->account))
        ->toThrow(ContactsException::class, 'Set contacts.list and contacts.family_list in config.yaml');

    expect($this->iCloud->asked)->toBe([]);
});

it('keeps the birthdays of the other account', function () {
    storeContactBirthday(2, 'Els Wouters', '1982-04-04');

    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account);

    expect(ContactBirthday::query()->where('account', 2)->count())->toBe(1);
});

it('never sends the password to a host outside icloud.com', function () {
    Http::fake(['https://contacts.icloud.com/' => Http::response('<multistatus xmlns="DAV:"><response><href>/</href><propstat><prop><current-user-principal><href>https://contacts.example.com/123456/principal/</href></current-user-principal></prop></propstat></response></multistatus>', 207)]);

    expect(fn () => app(SyncContactsAction::class)->execute($this->account))
        ->toThrow(ContactsException::class, 'iCloud pointed to a host that is not an iCloud host. The password is never sent there.');

    Http::assertSentCount(1);
});
