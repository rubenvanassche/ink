<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    fakeDisk('local');
});

function frameResponse(string $byte = "\x00", array $headers = []): array
{
    $bytes = str_repeat($byte, 960_000);

    return [$bytes, 200, [
        'ETag' => '"'.hash('xxh128', $bytes).'"',
        'Content-Length' => '960000',
        'Content-Type' => 'application/octet-stream',
        'X-Sleep-Seconds' => '2400',
        ...$headers,
    ]];
}

it('sends the headers of the firmware to the local endpoint', function () {
    Http::fake(['*' => Http::response(...frameResponse())]);

    $this->artisan('simulate-device', ['--wake' => 'button', '--battery-mv' => '3720', '--rssi' => '-71'])->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === route('deviceFrames.show')
        && $request->method() === 'GET'
        && $request->header('X-Wake-Reason') === ['button']
        && $request->header('X-Battery-Mv') === ['3720']
        && $request->header('X-Rssi') === ['-71']
        && $request->header('X-Device-Id') === ['simulator']
        && $request->header('User-Agent') === ['familieframe/simulator']
        && $request->header('X-Reset-Reason') === ['deepsleep']
        && ! $request->hasHeader('If-None-Match')
        && ! $request->hasHeader('Accept-Encoding'));
});

it('checks a frame, writes it as a picture and remembers its ETag', function () {
    [$bytes, , $headers] = frameResponse("\x26");

    Http::fake(['*' => Http::sequence()->push($bytes, 200, $headers)->push('', 304, ['ETag' => $headers['ETag'], 'X-Sleep-Seconds' => '2390'])]);

    $path = Storage::disk('local')->path('simulator/frame-'.substr(hash('xxh128', $bytes), 0, 12).'.png');

    $this->artisan('simulate-device', ['url' => 'http://frame.test/api/frame'])
        ->expectsOutputToContain('Answered 200')
        ->expectsOutputToContain('The contract holds. Sleep 2400 s.')
        ->expectsOutputToContain("Frame written to {$path}")
        ->assertSuccessful();

    expect(getimagesize($path))->toMatchArray([0 => 1200, 1 => 1600]);

    $this->artisan('simulate-device', ['url' => 'http://frame.test/api/frame'])
        ->expectsOutputToContain('Not modified, the panel keeps its picture. Sleep 2390 s.')
        ->assertSuccessful();

    Http::assertSentInOrder([
        fn (Request $request) => ! $request->hasHeader('If-None-Match') && ! $request->hasHeader('X-Prev-Result'),
        fn (Request $request) => $request->header('If-None-Match') === [$headers['ETag']]
            && $request->header('X-Prev-Result') === ['ok']
            && $request->header('X-Failed-Wakes') === ['0']
            && $request->hasHeader('X-Prev-Awake-Ms'),
    ]);
});

it('sends a voltage below the cutoff and reports the low battery wake next time, like the device', function () {
    Http::fake(['*' => Http::response(...frameResponse(headers: ['X-Sleep-Seconds' => '86400']))]);

    $this->artisan('simulate-device', ['--low-battery' => true])
        ->expectsOutputToContain('The contract holds. Sleep 86400 s.')
        ->expectsOutputToContain('The battery is below the cutoff')
        ->assertSuccessful();

    $this->artisan('simulate-device', ['--battery-mv' => '4100'])->assertSuccessful();

    [$low, $charged] = Http::recorded()->map(fn (array $pair) => $pair[0])->all();

    expect($low->header('X-Battery-Mv'))->toBe(['3250'])
        ->and($charged->header('X-Battery-Mv'))->toBe(['4100'])
        ->and($charged->header('X-Prev-Result'))->toBe(['low_battery'])
        ->and($charged->header('X-Failed-Wakes'))->toBe(['0'])
        ->and($charged->hasHeader('If-None-Match'))->toBeFalse();
});

it('forgets the remembered ETag on request', function () {
    Http::fake(['*' => Http::response(...frameResponse())]);

    $this->artisan('simulate-device')->assertSuccessful();
    $this->artisan('simulate-device', ['--forget' => true])
        ->expectsOutputToContain('Forgot the remembered ETag')
        ->assertSuccessful();

    $requests = Http::recorded()->map(fn (array $pair) => $pair[0]);

    expect($requests[0]->hasHeader('If-None-Match'))->toBeFalse()
        ->and($requests[1]->hasHeader('If-None-Match'))->toBeFalse();
});

it('fails when the answer breaks the contract', function (array $response, string $problem) {
    Http::fake(['*' => Http::response(...$response)]);

    $this->artisan('simulate-device', ['--etag' => '"abc"'])
        ->expectsOutputToContain("FAIL {$problem}")
        ->assertFailed();
})->with([
    'a short body' => [[str_repeat("\x00", 1000), 200, ['ETag' => '"x"', 'Content-Length' => '1000', 'X-Sleep-Seconds' => '60']], 'The body has 1000 bytes instead of 960,000.'],
    'a wrong length header' => [frameResponse(headers: ['Content-Length' => '959999']), 'Content-Length is `959999` instead of 960000.'],
    'no length header' => [frameResponse(headers: ['Content-Length' => '']), 'Content-Length is `` instead of 960000.'],
    'chunked encoding' => [frameResponse(headers: ['Transfer-Encoding' => 'chunked']), 'The response uses chunked encoding.'],
    'compression' => [frameResponse(headers: ['Content-Encoding' => 'gzip']), 'The response is compressed with `gzip`.'],
    'an ETag of other bytes' => [frameResponse(headers: ['ETag' => '"00000000000000000000000000000000"']), 'ETag is not the xxh128 hash of the body.'],
    'an ETag without quotes' => [frameResponse(headers: ['ETag' => hash('xxh128', str_repeat("\x00", 960_000))]), 'ETag `'.hash('xxh128', str_repeat("\x00", 960_000)).'` is not 32 hexadecimal characters in quotes.'],
    'no sleep time' => [frameResponse(headers: ['X-Sleep-Seconds' => '']), 'X-Sleep-Seconds `` is not a whole number of seconds.'],
    'a sleep time too short' => [frameResponse(headers: ['X-Sleep-Seconds' => '30']), 'X-Sleep-Seconds 30 is outside 60 seconds to 24 hours.'],
    'a sleep time too long' => [frameResponse(headers: ['X-Sleep-Seconds' => '90000']), 'X-Sleep-Seconds 90000 is outside 60 seconds to 24 hours.'],
    'a nibble that is no ink' => [frameResponse("\x77"), 'The body is not a frame'],
    'a 304 with a body' => [['x', 304, ['ETag' => '"abc"', 'X-Sleep-Seconds' => '60']], 'The 304 response has a body.'],
    'a 304 with another ETag' => [['', 304, ['ETag' => '"def"', 'X-Sleep-Seconds' => '60']], 'The 304 response has ETag `"def"` instead of the `"abc"` that was sent.'],
    'a 503 with another sleep time' => [['', 503, ['X-Sleep-Seconds' => '60']], 'A 503 response must ask for one hour of sleep.'],
    'another status' => [['oops', 500, ['X-Sleep-Seconds' => '60']], 'Status 500 is not part of the contract.'],
]);

it('fails on a 304 to a request without an ETag', function () {
    Http::fake(['*' => Http::response('', 304, ['ETag' => '"abc"', 'X-Sleep-Seconds' => '60'])]);

    $this->artisan('simulate-device')
        ->expectsOutputToContain('FAIL The server answered 304 to a request without If-None-Match.')
        ->assertFailed();
});

it('reports a 503 and the failed wake with the next request', function () {
    Http::fake(['*' => Http::sequence()->push('', 503, ['X-Sleep-Seconds' => '3600'])->push(...frameResponse())]);

    $this->artisan('simulate-device')
        ->expectsOutputToContain('The server has no frame (503).')
        ->assertFailed();

    $this->artisan('simulate-device')->assertSuccessful();

    $second = Http::recorded()[1][0];

    expect($second->header('X-Prev-Result'))->toBe(['http_failed'])
        ->and($second->header('X-Failed-Wakes'))->toBe(['1']);
});

it('fails when the server cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    $this->artisan('simulate-device')
        ->expectsOutputToContain('The request failed: Connection refused')
        ->assertFailed();
});
