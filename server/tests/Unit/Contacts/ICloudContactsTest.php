<?php

use App\Contacts\ContactsException;
use App\Contacts\ICloudAccount;
use App\Contacts\ICloudContacts;
use App\Contacts\VCard;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeICloud;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->account = new ICloudAccount(1, 'person1@example.com', 'abcd-efgh-ijkl-mnop');
    $this->iCloud = new FakeICloud;
});

it('finds the address book on the partition host by discovery', function () {
    $this->iCloud->fake();

    $addressBook = app(ICloudContacts::class)->addressBook($this->account, null);

    expect($addressBook->home)->toBe('https://p42-contacts.icloud.com:443/123456/carddavhome/')
        ->and($addressBook->url)->toBe('https://p42-contacts.icloud.com:443/123456/carddavhome/card/')
        ->and($addressBook->ctag)->toBe('ctag-1')
        ->and($this->iCloud->asked)->toBe(['root', 'principal', 'home']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://contacts.icloud.com/123456/principal/');
});

it('uses the cached home without discovery', function () {
    $this->iCloud->fake();

    app(ICloudContacts::class)->addressBook($this->account, $this->iCloud->home);

    expect($this->iCloud->asked)->toBe(['home']);
});

it('runs discovery again when the cached home answers 401, 403 or 404', function (int $status) {
    $this->iCloud->fail = ['old home' => $status];
    $this->iCloud->fake();

    $addressBook = app(ICloudContacts::class)->addressBook($this->account, $this->iCloud->oldHome);

    expect($addressBook->home)->toBe('https://p42-contacts.icloud.com:443/123456/carddavhome/')
        ->and($this->iCloud->asked)->toBe(['old home', 'root', 'principal', 'home']);
})->with([401, 403, 404]);

it('does not run discovery again after another failure', function () {
    $this->iCloud->fail = ['home' => 500];
    $this->iCloud->fake();

    expect(fn () => app(ICloudContacts::class)->addressBook($this->account, $this->iCloud->home))
        ->toThrow(ContactsException::class, 'iCloud answered HTTP 500 when asked for the address books.');

    expect($this->iCloud->asked)->toBe(['home']);
});

it('runs discovery once and then gives the refused password', function () {
    $this->iCloud->fail = ['home' => 401, 'root' => 401];
    $this->iCloud->fake();

    expect(fn () => app(ICloudContacts::class)->addressBook($this->account, $this->iCloud->home))
        ->toThrow(ContactsException::class, 'iCloud refused the app-specific password (HTTP 401).');

    expect($this->iCloud->asked)->toBe(['home', 'root']);
});

it('explains a home without an address book', function () {
    Http::fake(['*' => Http::response('<?xml version="1.0"?><multistatus xmlns="DAV:"><response><href>/123456/carddavhome/</href><propstat><prop><resourcetype><collection/></resourcetype></prop><status>HTTP/1.1 200 OK</status></propstat></response></multistatus>', 207)]);

    expect(fn () => app(ICloudContacts::class)->addressBook($this->account, $this->iCloud->home))
        ->toThrow(ContactsException::class, 'iCloud gave an unexpected answer for the address books: the home holds no address book.');
});

it('explains an account without a principal', function () {
    Http::fake(['*' => Http::response('<?xml version="1.0"?><multistatus xmlns="DAV:"><response><href>/</href></response></multistatus>', 207)]);

    expect(fn () => app(ICloudContacts::class)->addressBook($this->account, null))
        ->toThrow(ContactsException::class, 'iCloud gave an unexpected answer for the account: no current-user-principal.');
});

it('asks for the lists with a filter on the kind and reads them', function () {
    $this->iCloud->groups = [FakeICloud::group('Ink', ['A1', 'B2']), FakeICloud::group('Collega\'s', ['C3'])];
    $this->iCloud->fake();

    $contacts = app(ICloudContacts::class);

    $groups = $contacts->groups($this->account, $contacts->addressBook($this->account, $this->iCloud->home));

    expect(array_map(fn (VCard $group) => $group->fullName, $groups))->toBe(['Ink', 'Collega\'s'])
        ->and($groups[0]->members)->toBe(['A1', 'B2']);

    Http::assertSent(fn (Request $request) => $request->method() === 'REPORT'
        && str_contains($request->body(), '<c:prop-filter name="X-ADDRESSBOOKSERVER-KIND"><c:text-match collation="i;unicode-casemap" match-type="equals">group</c:text-match></c:prop-filter>'));
});

it('asks for the cards with a birthday with a filter on BDAY and leaves out lists', function () {
    $this->iCloud->cards = [
        FakeICloud::card('A1', 'Lotte Janssens', 'Janssens;Lotte;;;', '2016-06-12'),
        FakeICloud::group('Ink', ['A1']),
    ];
    $this->iCloud->fake();

    $contacts = app(ICloudContacts::class);

    $cards = $contacts->cardsWithBirthday($this->account, $contacts->addressBook($this->account, $this->iCloud->home));

    expect($cards)->toHaveCount(1)
        ->and($cards[0]->firstName)->toBe('Lotte')
        ->and($cards[0]->birthday->year)->toBe(2016);

    Http::assertSent(fn (Request $request) => $request->method() === 'REPORT' && str_contains($request->body(), '<c:prop-filter name="BDAY"/>'));
});
