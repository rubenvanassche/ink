<?php

use App\HomeAssistant\HomeAssistantClient;
use App\HomeAssistant\HomeAssistantException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

function homeAssistant(?string $url = 'http://ha.test:8123/', ?string $token = 'secret-token'): HomeAssistantClient
{
    return new HomeAssistantClient($url, $token, 20);
}

it('sends the token and asks for JSON', function () {
    Http::fake(['ha.test:8123/api/calendars*' => Http::response([['entity_id' => 'calendar.thuis']])]);

    $answer = homeAssistant()->get('/api/calendars', ['start' => '2027-01-11T00:00:00+01:00']);

    expect($answer)->toBe([['entity_id' => 'calendar.thuis']]);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/calendars?start=2027-01-11T00%3A00%3A00%2B01%3A00'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
        && $request->hasHeader('Accept', 'application/json'));
});

it('reads the address and the token from the services config', function () {
    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'from-config', 'timeout' => 5]]);

    Http::fake(['*' => Http::response([])]);

    app(HomeAssistantClient::class)->get('/api/');

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer from-config'));
});

it('says which variable is missing', function (?string $url, ?string $token, string $variable) {
    expect(fn () => homeAssistant($url, $token)->get('/api/calendars'))
        ->toThrow(HomeAssistantException::class, "{$variable} is not set.");

    expect(homeAssistant($url, $token)->isConfigured())->toBeFalse();
})->with([
    'no address' => [null, 'secret-token', 'HOME_ASSISTANT_URL'],
    'empty address' => ['', 'secret-token', 'HOME_ASSISTANT_URL'],
    'no token' => ['http://ha.test:8123', null, 'HOME_ASSISTANT_TOKEN'],
]);

it('says when Home Assistant cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    expect(fn () => homeAssistant()->get('/api/calendars'))
        ->toThrow(HomeAssistantException::class, 'Home Assistant at http://ha.test:8123 cannot be reached: Connection refused');
});

it('says when the token is refused, without the token', function (int $status) {
    Http::fake(['*' => Http::response('401: Unauthorized', $status)]);

    try {
        homeAssistant()->get('/api/calendars');
    } catch (HomeAssistantException $exception) {
        expect($exception->getMessage())->toBe("Home Assistant refused the access token (HTTP {$status}). Make a new long lived access token and set HOME_ASSISTANT_TOKEN.")
            ->and($exception->getMessage())->not->toContain('secret-token')
            ->and($exception->status)->toBe($status);

        return;
    }

    $this->fail('No exception.');
})->with([401, 403]);

it('reports any other failure with its status', function () {
    Http::fake(['*' => Http::response('', 500)]);

    expect(fn () => homeAssistant()->get('/api/calendars'))
        ->toThrow(HomeAssistantException::class, 'Home Assistant answered HTTP 500 for /api/calendars.');
});

it('refuses an answer that is not JSON', function () {
    Http::fake(['*' => Http::response('<html>Login</html>')]);

    expect(fn () => homeAssistant()->get('/api/calendars'))
        ->toThrow(HomeAssistantException::class, 'Home Assistant gave an unexpected answer for /api/calendars: the answer is not JSON.');
});

it('tries a request once', function () {
    Http::fake(['*' => Http::response('', 503)]);

    expect(fn () => homeAssistant()->get('/api/calendars'))->toThrow(HomeAssistantException::class);

    Http::assertSentCount(1);
});

it('calls a service that returns data with return_response', function () {
    Http::fake(['ha.test:8123/api/services/weather/get_forecasts*' => Http::response(['changed_states' => [], 'service_response' => ['weather.thuis' => ['forecast' => []]]])]);

    $answer = homeAssistant()->callService('weather', 'get_forecasts', ['entity_id' => 'weather.thuis', 'type' => 'hourly'], returnResponse: true);

    expect($answer['service_response'])->toBe(['weather.thuis' => ['forecast' => []]]);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'http://ha.test:8123/api/services/weather/get_forecasts?return_response'
        && $request->body() === '{"entity_id":"weather.thuis","type":"hourly"}'
        && $request->hasHeader('Authorization', 'Bearer secret-token'));
});

it('calls a service without data with an empty JSON object', function () {
    Http::fake(['*' => Http::response([])]);

    homeAssistant()->callService('homeassistant', 'check_config');

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/homeassistant/check_config'
        && $request->body() === '{}');
});

it('renders a template and returns its text', function () {
    Http::fake(['ha.test:8123/api/template' => Http::response('{"weather.thuis": "irm_kmi"}')]);

    expect(homeAssistant()->callTemplate("{{ integration_entities('irm_kmi') }}"))->toBe('{"weather.thuis": "irm_kmi"}');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['template'] === "{{ integration_entities('irm_kmi') }}");
});

it('reports a failed service call with its status, without the token', function () {
    Http::fake(['*' => Http::response('', 400)]);

    expect(fn () => homeAssistant()->callService('weather', 'get_forecasts', ['entity_id' => 'weather.thuis']))
        ->toThrow(HomeAssistantException::class, 'Home Assistant answered HTTP 400 for /api/services/weather/get_forecasts.');
});
