<?php

use App\Contacts\Actions\SyncContactsAction;
use App\Contacts\ContactsException;
use App\Contacts\ICloudAccount;
use App\Models\ContactAccount;
use App\Models\ContactBirthday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeICloud;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();

    config(['frame.contacts.list' => 'Ink', 'frame.contacts.family_list' => 'Ink Gezin']);

    $this->account = new ICloudAccount(1, 'person1@example.com', 'abcd-efgh-ijkl-mnop');

    $this->iCloud = new FakeICloud;
    $this->iCloud->groups = [
        FakeICloud::group('Ink', ['OMA', 'JAN', 'GEEN-DATUM']),
        FakeICloud::group('Ink Gezin', ['LOTTE']),
        FakeICloud::group('Collega\'s', ['COLLEGA']),
    ];
    $this->iCloud->cards = [
        FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-20'),
        FakeICloud::card('JAN', 'Jan Peeters', 'Peeters;Jan;;;', ';X-APPLE-OMIT-YEAR=1604:1604-02-18'),
        FakeICloud::card('LOTTE', 'Lotte Janssens', 'Janssens;Lotte;;;', '2016-06-12'),
        FakeICloud::card('COLLEGA', 'Tom Wouters', 'Wouters;Tom;;;', '1979-10-03'),
    ];
});

/** @return array<int, array<string, mixed>> */
function storedContacts(): array
{
    return ContactBirthday::query()
        ->orderBy('month')
        ->get()
        ->map(fn (ContactBirthday $birthday) => $birthday->only(['first_name', 'full_name', 'month', 'day', 'year', 'family']))
        ->all();
}

it('stores the birthdays of the members of the two lists, and only what the frame needs', function () {
    $this->iCloud->fake();

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect(storedContacts())->toBe([
        ['first_name' => 'Maria', 'full_name' => 'Maria Claes', 'month' => 1, 'day' => 20, 'year' => 1950, 'family' => false],
        ['first_name' => 'Jan', 'full_name' => 'Jan Peeters', 'month' => 2, 'day' => 18, 'year' => null, 'family' => false],
        ['first_name' => 'Lotte', 'full_name' => 'Lotte Janssens', 'month' => 6, 'day' => 12, 'year' => 2016, 'family' => true],
    ])
        ->and(ContactBirthday::query()->first()->uid_hash)->toBe(hash('sha256', 'OMA'))
        ->and(array_keys(ContactBirthday::query()->first()->getAttributes()))->toBe(['id', 'contact_account_id', 'uid_hash', 'first_name', 'full_name', 'month', 'day', 'year', 'family'])
        ->and($sync->changed)->toBeTrue()
        ->and($sync->cardsWithBirthday)->toBe(4)
        ->and($sync->listMembers)->toBe(3)
        ->and($sync->listBirthdays)->toBe(2)
        ->and($sync->familyListMembers)->toBe(1)
        ->and($sync->familyListBirthdays)->toBe(1)
        ->and($sync->birthdays)->toBe(3)
        ->and($sync->problems)->toBe([])
        ->and($this->iCloud->asked)->toBe(['root', 'principal', 'home', 'groups', 'cards']);

    $account = ContactAccount::query()->sole();

    expect($account->number)->toBe(1)
        ->and($account->username_hash)->toBe(hash('sha256', 'person1@example.com'))
        ->and($account->home_url)->toBe($this->iCloud->home)
        ->and($account->ctag)->toBe('ctag-1')
        ->and($account->synced_at->toIso8601String())->toBe('2026-12-10T03:00:00+00:00')
        ->and($account->changed_at->toIso8601String())->toBe('2026-12-10T03:00:00+00:00')
        ->and(json_encode($account->getAttributes()))->not->toContain('person1@example.com')->not->toContain('abcd-efgh');
});

it('makes a member of the family list family also when it is in both lists', function () {
    $this->iCloud->groups = [FakeICloud::group('Ink', ['LOTTE']), FakeICloud::group('Ink Gezin', ['LOTTE'])];
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect(ContactBirthday::query()->sole()->family)->toBeTrue();
});

it('finds a list without regard to case and joins two lists with the same name', function () {
    $this->iCloud->groups = [FakeICloud::group('ink', ['OMA'], 'G1'), FakeICloud::group('INK', ['JAN'], 'G2'), FakeICloud::group('ink gezin', ['LOTTE'])];
    $this->iCloud->fake();

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect($sync->listMembers)->toBe(2)
        ->and(ContactBirthday::query()->count())->toBe(3);
});

it('stops after one request when the address book and the lists did not change', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    $this->iCloud->asked = [];

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-11 04:00'));

    expect($this->iCloud->asked)->toBe(['home'])
        ->and($sync->changed)->toBeFalse()
        ->and($sync->birthdays)->toBe(3)
        ->and($sync->listMembers)->toBe(3)
        ->and(ContactAccount::query()->sole()->synced_at->toIso8601String())->toBe('2026-12-11T03:00:00+00:00')
        ->and(ContactAccount::query()->sole()->changed_at->toIso8601String())->toBe('2026-12-10T03:00:00+00:00');
});

it('asks again when the ctag changed', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    $this->iCloud->ctag = 'ctag-2';
    $this->iCloud->cards = [FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-21')];
    $this->iCloud->asked = [];

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-11 04:00'));

    expect($this->iCloud->asked)->toBe(['home', 'groups', 'cards'])
        ->and($sync->changed)->toBeTrue()
        ->and(storedContacts())->toBe([['first_name' => 'Maria', 'full_name' => 'Maria Claes', 'month' => 1, 'day' => 21, 'year' => 1950, 'family' => false]]);
});

it('asks again when the list names in config.yaml changed', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    config(['frame.contacts.list' => 'Collega\'s']);

    $this->iCloud->asked = [];

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-11 04:00'));

    expect($this->iCloud->asked)->toBe(['home', 'groups', 'cards'])
        ->and(collect(storedContacts())->pluck('first_name')->all())->toBe(['Lotte', 'Tom']);
});

it('keeps the last good copy and the error when iCloud fails', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    $this->iCloud->ctag = 'ctag-2';
    $this->iCloud->fail = ['cards' => 503];

    expect(fn () => app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-11 04:00')))
        ->toThrow(ContactsException::class, 'iCloud answered HTTP 503 when asked for the cards with a birthday.');

    $account = ContactAccount::query()->sole();

    expect(ContactBirthday::query()->count())->toBe(3)
        ->and($account->synced_at->toIso8601String())->toBe('2026-12-10T03:00:00+00:00')
        ->and($account->failed_at->toIso8601String())->toBe('2026-12-11T03:00:00+00:00')
        ->and($account->error)->toBe('iCloud answered HTTP 503 when asked for the cards with a birthday.')
        ->and($account->ctag)->toBe('ctag-1');
});

it('keeps the last good copy when the password is refused, and says so', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    $this->iCloud->fail = ['home' => 401, 'root' => 401];
    $this->iCloud->asked = [];

    expect(fn () => app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-11 04:00')))
        ->toThrow(ContactsException::class, 'iCloud refused the app-specific password (HTTP 401). It may have been revoked');

    expect($this->iCloud->asked)->toBe(['home', 'root'])
        ->and(ContactBirthday::query()->count())->toBe(3)
        ->and(ContactAccount::query()->sole()->error)->toStartWith('iCloud refused the app-specific password');
});

it('fails when neither list exists, and keeps the last good copy', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    config(['frame.contacts.list' => 'Inkt', 'frame.contacts.family_list' => 'Inkt Gezin']);

    expect(fn () => app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-11 04:00')))
        ->toThrow(ContactsException::class, 'This account has no list named "Inkt" and "Inkt Gezin". Check the names under contacts: in config.yaml against the lists in Contacts.');

    expect(ContactBirthday::query()->count())->toBe(3);
});

it('stores the members of one list and keeps the other as a problem', function () {
    config(['frame.contacts.family_list' => 'Gezin']);

    $this->iCloud->fake();

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect($sync->problems)->toBe(['This account has no list named "Gezin".'])
        ->and(ContactAccount::query()->sole()->problems)->toBe(['This account has no list named "Gezin".'])
        ->and(collect(storedContacts())->pluck('first_name')->all())->toBe(['Maria', 'Jan']);
});

it('works with only the family list', function () {
    config(['frame.contacts.list' => null]);

    $this->iCloud->fake();

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect($sync->problems)->toBe([])
        ->and(collect(storedContacts())->pluck('first_name')->all())->toBe(['Lotte']);
});

it('asks nothing without list names in config.yaml', function () {
    config(['frame.contacts.list' => null, 'frame.contacts.family_list' => ' ']);

    $this->iCloud->fake();

    expect(fn () => app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00')))
        ->toThrow(ContactsException::class, 'Set contacts.list (and contacts.family_list) in config.yaml to the names of the lists in Contacts.');

    expect($this->iCloud->asked)->toBe([]);
});

it('asks nothing when the password is not set', function () {
    $this->iCloud->fake();

    expect(fn () => app(SyncContactsAction::class)->execute(new ICloudAccount(2, 'person2@example.com', ''), brussels('2026-12-10 04:00')))
        ->toThrow(ContactsException::class, 'ICLOUD_2_APP_PASSWORD is not set.');

    expect($this->iCloud->asked)->toBe([])
        ->and(ContactAccount::query()->sole()->error)->toStartWith('ICLOUD_2_APP_PASSWORD is not set.');
});

it('skips a birthday it cannot read with a log line without the date or the name', function () {
    Log::spy();

    $this->iCloud->cards[] = FakeICloud::card('RAAR', 'Raf Raar', 'Raar;Raf;;;', ':17/05/1980');
    $this->iCloud->groups[0] = FakeICloud::group('Ink', ['OMA', 'JAN', 'RAAR']);
    $this->iCloud->fake();

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect($sync->skippedBirthdays)->toBe(1)
        ->and($sync->birthdays)->toBe(3);

    Log::shouldHaveReceived('warning')->once()->with('Contacts account 1: skipped a birthday in a form that cannot be read: BDAY:nn/nn/nnnn');
});

it('stores a card once when the answer holds it twice, and skips cards without a UID', function () {
    $this->iCloud->cards[] = FakeICloud::card('OMA', 'Maria Claes', 'Claes;Maria;;;', '1950-01-20');
    $this->iCloud->cards[] = "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Zonder Uid\r\nBDAY:1990-01-01\r\nEND:VCARD\r\n";
    $this->iCloud->fake();

    $sync = app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    expect($sync->birthdays)->toBe(3);
});

it('forgets what it stored when the number points to another Apple ID', function () {
    $this->iCloud->fake();

    app(SyncContactsAction::class)->execute($this->account, brussels('2026-12-10 04:00'));

    $this->iCloud->cards = [];
    $this->iCloud->asked = [];

    app(SyncContactsAction::class)->execute(new ICloudAccount(1, 'someone-else@example.com', 'abcd-efgh-ijkl-mnop'), brussels('2026-12-11 04:00'));

    expect($this->iCloud->asked)->toBe(['root', 'principal', 'home', 'groups', 'cards'])
        ->and(ContactBirthday::query()->count())->toBe(0)
        ->and(ContactAccount::query()->sole()->username_hash)->toBe(hash('sha256', 'someone-else@example.com'));
});
