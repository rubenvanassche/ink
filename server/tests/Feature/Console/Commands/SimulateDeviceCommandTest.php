<?php

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\Chrome;
use App\Models\DeviceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeChrome;

uses(RefreshDatabase::class);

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

/*
 * The Tesserae mode. These tests fake the answers to check the checks; the last ones let the
 * simulator talk to the real endpoints of this application.
 */
function tesseraeFrameAnswers(string $frameBytes, array $frameJson = [], array $statusJson = [], array $frameHeaders = []): array
{
    $renderId = substr(hash('sha256', $frameBytes), 0, 16);
    $date = ['Date' => gmdate('D, d M Y H:i:s').' GMT'];

    return [
        '*/api/app/v1' => Http::response(['product' => 'tesserae', 'api' => ['name' => 'companion', 'version' => 1]], 200, $date),
        '*/api/v1/device/discover' => Http::response(['status' => 200, 'registered' => true, 'device_token' => 'secret', 'device_id' => 'seeed_ee02_5eed02'], 200, $date),
        '*/frame*' => Http::response([
            'url' => "http://device.test/api/v1/device/seeed_ee02_5eed02/renders/{$renderId}.bin?frame=device/2026-12-04/1500",
            'format' => 'bin',
            'panel_w' => 1200,
            'panel_h' => 1600,
            'render_id' => $renderId,
            'button_wake_s' => 0,
            ...$frameJson,
        ], 200, ['ETag' => "\"{$renderId}\"", ...$date, ...$frameHeaders]),
        '*/renders/*' => Http::response($frameBytes, 200, ['Content-Length' => (string) strlen($frameBytes), ...$date]),
        '*/status' => Http::response(['status' => 200, 'config' => ['button_wake_s' => 0], 'next_poll_s' => 2400, 'server_time' => time(), ...$statusJson], 200, $date),
    ];
}

it('pairs, fetches, downloads, paints with the Tesserae palette and posts its status like the firmware', function () {
    $bytes = str_repeat("\x01\x23\x56", 320_000);
    Http::fake(tesseraeFrameAnswers($bytes));

    $path = Storage::disk('local')->path('simulator/tesserae-frame-'.substr(hash('sha256', $bytes), 0, 16).'.png');

    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true])
        ->expectsOutputToContain('Registered as `seeed_ee02_5eed02`.')
        ->expectsOutputToContain("Painted. Frame written to {$path}")
        ->expectsOutputToContain('The Tesserae protocol holds. Sleep 2400 s.')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://device.test/api/v1/device/discover'
        && $request['mac'] === 'aa:bb:cc:5e:ed:02'
        && $request['device_id'] === 'Seeed_EE02_5eed02'
        && $request['kind'] === 'seeed_ee02');
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/frame')
        && $request->header('Authorization') === ['Bearer secret']
        && ! $request->hasHeader('If-None-Match'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/renders/') && ! $request->hasHeader('Authorization'));
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/status') && $request['battery_mv'] === 3950 && $request['ota'] === ['schema' => 1]);

    $image = imagecreatefrompng($path);
    $colour = fn (int $x) => imagecolorsforindex($image, imagecolorat($image, $x, 0));
    $palette = InkPalette::measured()->adaptedToWhite()->srgb;

    expect(getimagesize($path))->toMatchArray([0 => 1200, 1 => 1600])
        ->and(array_values(array_slice($colour(0), 0, 3)))->toBe($palette[Ink::Black->index()])
        ->and(array_values(array_slice($colour(1), 0, 3)))->toBe($palette[Ink::White->index()])
        ->and(array_values(array_slice($colour(2), 0, 3)))->toBe($palette[Ink::Yellow->index()])
        ->and(array_values(array_slice($colour(3), 0, 3)))->toBe($palette[Ink::Red->index()])
        ->and(array_values(array_slice($colour(4), 0, 3)))->toBe($palette[Ink::Blue->index()])
        ->and(array_values(array_slice($colour(5), 0, 3)))->toBe($palette[Ink::Green->index()]);
});

it('waits without a token while the device is not approved', function () {
    Http::fake([
        '*/api/app/v1' => Http::response(['product' => 'tesserae', 'api' => ['name' => 'companion']], 200, ['Date' => gmdate('D, d M Y H:i:s').' GMT']),
        '*/api/v1/device/discover' => Http::response(['status' => 200, 'registered' => false, 'retry_after_s' => 60, 'next_step' => 'Run `php artisan approve-device x`.'], 200, ['Date' => gmdate('D, d M Y H:i:s').' GMT']),
    ]);

    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true])
        ->expectsOutputToContain('Not registered yet: Run `php artisan approve-device x`.')
        ->expectsOutputToContain('The Tesserae protocol holds. The device waits for approval and sleeps.')
        ->assertSuccessful();

    Http::assertSentCount(2);
});

it('sends the ETag after a paint and the button press without one', function () {
    $bytes = str_repeat("\x11", 960_000);
    Http::fake(tesseraeFrameAnswers($bytes));

    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true])->assertSuccessful();
    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true])->assertSuccessful();
    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true, '--wake' => 'button'])->assertSuccessful();

    $frames = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn ($request) => str_contains($request->url(), '/frame'))->values();
    $renderId = substr(hash('sha256', $bytes), 0, 16);

    expect($frames)->toHaveCount(3)
        ->and($frames[0]->hasHeader('If-None-Match'))->toBeFalse()
        ->and($frames[1]->header('If-None-Match'))->toBe(["\"{$renderId}\""])
        ->and($frames[2]->url())->toEndWith('/frame?button=refresh&button_event_id=1')
        ->and($frames[2]->hasHeader('If-None-Match'))->toBeFalse();
});

it('fails when an answer breaks the Tesserae protocol', function (string $frameBytes, array $frameJson, array $statusJson, array $frameHeaders, string $problem) {
    Http::fake(tesseraeFrameAnswers($frameBytes, $frameJson, $statusJson, $frameHeaders));

    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true])
        ->expectsOutputToContain("FAIL {$problem}")
        ->assertFailed();
})->with([
    'our own palette codes' => [str_repeat("\xF0", 960_000), [], [], [], 'The frame holds a nibble that is not a Tesserae ink code; the firmware paints it black.'],
    'a short frame' => [str_repeat("\x01", 1000), [], [], [], 'The download has 1000 bytes; the firmware paints only exactly 960,000.'],
    'an ETag that is not the render id' => [str_repeat("\x01", 960_000), [], [], ['ETag' => '"0000000000000000"'], 'The ETag `"0000000000000000"` is not the render_id in quotes'],
    'another format' => [str_repeat("\x01", 960_000), ['format' => 'png'], [], [], 'format is not `bin`.'],
    'an update offer' => [str_repeat("\x01", 960_000), [], ['ota' => ['payload' => 'x', 'signature' => 'y']], [], 'The answer holds `ota`'],
    'always on' => [str_repeat("\x01", 960_000), [], ['config' => ['always_on' => true]], [], 'The answer turns on always on mode'],
    'a sleep the firmware refuses' => [str_repeat("\x01", 960_000), [], ['next_poll_s' => 700_000], [], 'next_poll_s is missing or outside 30 seconds to 7 days'],
    'a button window' => [str_repeat("\x01", 960_000), ['button_wake_s' => 30], [], [], 'button_wake_s is not 0'],
]);

it('forgets its token after a 401, like the firmware', function () {
    Http::fake([
        ...tesseraeFrameAnswers(str_repeat("\x01", 960_000)),
        '*/frame*' => Http::response(['status' => 401], 401, ['Date' => gmdate('D, d M Y H:i:s').' GMT']),
    ]);

    $this->artisan('simulate-device', ['url' => 'http://device.test', '--tesserae' => true])
        ->expectsOutputToContain('The firmware wipes its token and pairs again on its next wake.')
        ->assertFailed();

    expect(json_decode(Storage::disk('local')->get('simulator/tesserae.json'), true)['token'])->toBeNull();
});

/*
 * The simulator against the endpoints of this application, in process: the first setup, the
 * approval, a wake that waits for its render, the wake that paints it, an unchanged wake and
 * a button press.
 */
it('completes a first setup, a paint, an unchanged wake and a button press against our own server', function () {
    fakeFramesDisk();
    $this->app->instance(Chrome::class, new FakeChrome(photoHeight: 40));
    $this->travelTo(brussels('2026-12-04 15:20:00'));

    Http::fake(function (Request $request) {
        $server = collect($request->headers())
            ->mapWithKeys(fn (array $values, string $name) => ['HTTP_'.strtoupper(str_replace('-', '_', $name)) => $values[0]])
            ->all();

        $response = $this->call($request->method(), $request->url(), [], [], [], [...$server, 'CONTENT_TYPE' => $request->header('Content-Type')[0] ?? ''], $request->body());

        return Http::response($response->baseResponse->getContent(), $response->getStatusCode(), $response->headers->all());
    });

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])
        ->expectsOutputToContain('Not registered yet')
        ->assertSuccessful();

    $this->artisan('approve-device', ['deviceId' => 'seeed_ee02_5eed02'])->assertSuccessful();

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])
        ->expectsOutputToContain('Registered as `seeed_ee02_5eed02`.')
        ->expectsOutputToContain('No frame yet (204)')
        ->expectsOutputToContain('The Tesserae protocol holds. Sleep 60 s.')
        ->assertSuccessful();

    $this->travel(65)->seconds();

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])
        ->expectsOutputToContain('Painted. Frame written to')
        ->expectsOutputToContain('The Tesserae protocol holds. Sleep 2335 s.')
        ->assertSuccessful();

    $this->travel(2335)->seconds();

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])
        ->expectsOutputToContain('No frame yet (204)')
        ->assertSuccessful();

    $this->travel(65)->seconds();

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])->expectsOutputToContain('Painted.')->assertSuccessful();
    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])->expectsOutputToContain('Not modified')->assertSuccessful();

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true, '--wake' => 'button'])
        ->expectsOutputToContain('No frame yet (204)')
        ->expectsOutputToContain('Sleep 60 s.')
        ->assertSuccessful();

    $this->travel(65)->seconds();

    $this->artisan('simulate-device', ['url' => 'http://localhost', '--tesserae' => true])
        ->expectsOutputToContain('Painted.')
        ->assertSuccessful();

    expect(DeviceRequest::query()->where('protocol', 'tesserae')->pluck('endpoint')->countBy()->all())
        ->toMatchArray(['discover' => 2, 'frame' => 7, 'status' => 7]);
});
