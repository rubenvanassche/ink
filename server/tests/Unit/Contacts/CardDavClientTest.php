<?php

use App\Contacts\CardDavClient;
use App\Contacts\ContactsException;
use App\Contacts\ICloudAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->account = new ICloudAccount(2, 'person2@example.com', 'abcd-efgh-ijkl-mnop');
});

function multistatus(string $responses): string
{
    return '<?xml version="1.0" encoding="UTF-8"?><multistatus xmlns="DAV:">'.$responses.'</multistatus>';
}

it('sends a PROPFIND with basic authentication, the depth and the XML body', function () {
    Http::fake(['contacts.icloud.com/*' => Http::response(multistatus('<response><href>/</href><propstat><prop><current-user-principal><href>/1/principal/</href></current-user-principal></prop><status>HTTP/1.1 200 OK</status></propstat></response>'), 207)]);

    $responses = (new CardDavClient(20))->propfind($this->account, 'https://contacts.icloud.com/', '<propfind/>', 0, 'the account');

    expect($responses)->toHaveCount(1)
        ->and($responses[0]->href)->toBe('/')
        ->and($responses[0]->href('current-user-principal'))->toBe('/1/principal/');

    Http::assertSent(fn (Request $request) => $request->method() === 'PROPFIND'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('person2@example.com:abcd-efgh-ijkl-mnop'))
        && $request->hasHeader('Depth', '0')
        && $request->body() === '<propfind/>');
});

it('keeps only the properties that were found', function () {
    Http::fake(['*' => Http::response(multistatus('<response><href>/a/</href>'
        .'<propstat><prop><displayname>Kaarten</displayname></prop><status>HTTP/1.1 200 OK</status></propstat>'
        .'<propstat><prop><getctag xmlns="http://calendarserver.org/ns/"/></prop><status>HTTP/1.1 404 Not Found</status></propstat>'
        .'</response>'), 207)]);

    $response = (new CardDavClient(20))->report($this->account, 'https://p1-contacts.icloud.com/a/', '<query/>', 'the cards')[0];

    expect($response->text('displayname'))->toBe('Kaarten')
        ->and($response->text('getctag'))->toBeNull();

    Http::assertSent(fn (Request $request) => $request->method() === 'REPORT' && $request->hasHeader('Depth', '1'));
});

it('says that the app-specific password was refused on a 401', function () {
    Http::fake(['*' => Http::response('', 401)]);

    expect(fn () => (new CardDavClient(20))->propfind($this->account, 'https://contacts.icloud.com/', '', 0, 'the account'))
        ->toThrow(ContactsException::class, 'iCloud refused the app-specific password (HTTP 401). It may have been revoked, or the Apple ID is wrong. Make a new app-specific password at account.apple.com and set ICLOUD_2_APP_PASSWORD.');
});

it('names the status of another failure', function () {
    Http::fake(['*' => Http::response('', 503)]);

    expect(fn () => (new CardDavClient(20))->report($this->account, 'https://p1-contacts.icloud.com/a/', '', 'the cards with a birthday'))
        ->toThrow(ContactsException::class, 'iCloud answered HTTP 503 when asked for the cards with a birthday.');
});

it('explains an address that cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));

    expect(fn () => (new CardDavClient(20))->propfind($this->account, 'https://contacts.icloud.com/', '', 0, 'the account'))
        ->toThrow(ContactsException::class, 'iCloud contacts at contacts.icloud.com cannot be reached: cURL error 6: Could not resolve host');
});

it('refuses an answer that is not XML', function () {
    Http::fake(['*' => Http::response('<html>', 207)]);

    expect(fn () => (new CardDavClient(20))->propfind($this->account, 'https://contacts.icloud.com/', '', 0, 'the account'))
        ->toThrow(ContactsException::class, 'iCloud gave an unexpected answer for the account: the answer is not XML.');
});

it('never sends the password to a host outside icloud.com or without HTTPS', function (string $url, string $host) {
    Http::fake();

    expect(fn () => (new CardDavClient(20))->propfind($this->account, $url, '', 0, 'the account'))
        ->toThrow(ContactsException::class, "iCloud pointed to the host {$host}, which is not an iCloud host. The password is never sent there.");

    Http::assertNothingSent();
})->with([
    'another host' => ['https://contacts.example.com/1/', 'contacts.example.com'],
    'a host that only ends in icloud.com' => ['https://evilicloud.com/1/', 'evilicloud.com'],
    'plain HTTP' => ['http://p1-contacts.icloud.com/1/', 'p1-contacts.icloud.com'],
]);

it('asks nothing when a variable of the account is missing', function () {
    Http::fake();

    expect(fn () => (new CardDavClient(20))->propfind(new ICloudAccount(3, 'person3@example.com', null), 'https://contacts.icloud.com/', '', 0, 'the account'))
        ->toThrow(ContactsException::class, 'ICLOUD_3_APP_PASSWORD is not set. Add it to the environment of the web and scheduler services.');

    Http::assertNothingSent();
});

it('never shows the Apple ID or the password when dumped', function () {
    expect(print_r($this->account, true))->not->toContain('person2')->not->toContain('abcd');
});
