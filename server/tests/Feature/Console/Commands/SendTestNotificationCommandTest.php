<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5]]);
});

it('sends one test notification through the service of config.yaml', function () {
    Http::fake(['*' => Http::response([])]);

    config(['frame.notifications.service' => 'notify.mobile_app_telefoon']);

    $this->artisan('send-test-notification')
        ->expectsOutput('Sending a test notification through notify.mobile_app_telefoon...')
        ->expectsOutput('Home Assistant accepted the notification. Check the phone.')
        ->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/notify/mobile_app_telefoon'
        && $request->data() === ['title' => 'Familieframe', 'message' => 'Dit is een testbericht van het familieframe. Meldingen werken.']);
});

it('takes another service as an option', function () {
    Http::fake(['*' => Http::response([])]);

    $this->artisan('send-test-notification --service=notify.mobile_app_andere_telefoon')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/notify/mobile_app_andere_telefoon');
});

it('sends nothing without a service, or with something that is no notify service', function () {
    config(['frame.notifications.service' => null]);

    $this->artisan('send-test-notification')
        ->expectsOutputToContain('No notify service: set notifications.service in config.yaml')
        ->assertFailed();

    $this->artisan('send-test-notification --service=light.keuken')
        ->expectsOutput('`light.keuken` is not a notify service such as notify.mobile_app_telefoon.')
        ->assertFailed();

    Http::assertNothingSent();
});

it('says why Home Assistant refused', function () {
    Http::fake(['*' => Http::response('', 400)]);

    $this->artisan('send-test-notification --service=notify.mobile_app_telefoon')
        ->expectsOutput('Home Assistant answered HTTP 400 for /api/services/notify/mobile_app_telefoon.')
        ->assertFailed();
});
