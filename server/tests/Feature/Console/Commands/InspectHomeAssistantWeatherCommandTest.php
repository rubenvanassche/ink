<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 20]]);

    $this->travelTo(brussels('2027-03-16 15:00'));

    $this->inventory = storage_path('app/home-assistant/weather-inventory-20270316-140000.json');

    $this->beforeApplicationDestroyed(fn () => File::delete($this->inventory));
});

function fakeInventoryAnswers(): void
{
    Http::fake(fn (Request $request) => match (true) {
        str_ends_with($request->url(), '/api/config') => Http::response(['latitude' => 50.8467, 'longitude' => 4.3525, 'elevation' => 30, 'time_zone' => 'Europe/Brussels', 'unit_system' => ['temperature' => '°C', 'wind_speed' => 'm/s'], 'version' => '2026.12.1', 'location_name' => 'Thuis', 'components' => ['sun']]),
        str_ends_with($request->url(), '/api/services') => Http::response([
            ['domain' => 'light', 'services' => ['turn_on' => []]],
            ['domain' => 'weather', 'services' => ['get_forecasts' => ['fields' => ['type' => []], 'response' => ['optional' => false]]]],
            ['domain' => 'irm_kmi', 'services' => ['get_forecasts_radar' => ['fields' => ['include_past_forecasts' => []], 'response' => ['optional' => false]]]],
        ]),
        str_ends_with($request->url(), '/api/states') => Http::response([
            ['entity_id' => 'weather.thuis', 'state' => 'rainy', 'attributes' => ['temperature' => 8, 'supported_features' => 3, 'friendly_name' => 'Thuis']],
            ['entity_id' => 'binary_sensor.thuis_waarschuwing', 'state' => 'off', 'attributes' => ['warnings' => [], 'device_class' => 'safety', 'friendly_name' => 'Thuis Waarschuwing']],
            ['entity_id' => 'sensor.thuis_graspollen', 'state' => 'none', 'attributes' => ['device_class' => 'enum', 'friendly_name' => 'Thuis Graspollen']],
            ['entity_id' => 'sensor.buiten_pm25', 'state' => '12', 'attributes' => ['device_class' => 'pm25', 'unit_of_measurement' => 'µg/m³', 'friendly_name' => 'Buiten']],
            ['entity_id' => 'light.keuken', 'state' => 'on', 'attributes' => ['friendly_name' => 'Keuken']],
            ['entity_id' => 'sensor.wasmachine', 'state' => 'idle', 'attributes' => ['friendly_name' => 'Wasmachine']],
        ]),
        str_ends_with($request->url(), '/api/template') => Http::response('{"weather.thuis": "irm_kmi", "binary_sensor.thuis_waarschuwing": "irm_kmi"}'),
        str_contains($request->url(), '/api/services/weather/get_forecasts') => Http::response(['changed_states' => [], 'service_response' => ['weather.thuis' => ['forecast' => [['datetime' => '2027-03-16T15:00:00+01:00', 'condition' => 'rainy', 'temperature' => 8]]]]]),
        str_contains($request->url(), '/api/services/irm_kmi/get_forecasts_radar') => Http::response(['changed_states' => [], 'service_response' => ['weather.thuis' => ['forecast' => [['datetime' => '2027-03-16T15:00:00+01:00', 'precipitation' => 0, 'unit' => 'mm/h']]]]]),
    });
}

it('lists the relevant entities and writes every raw answer to a file', function () {
    fakeInventoryAnswers();

    $this->artisan('inspect-home-assistant-weather')
        ->expectsOutputToContain('Home Assistant 2026.12.1 at latitude 50.8467, longitude 4.3525, time zone Europe/Brussels')
        ->expectsTable(['Entity', 'Integration', 'State', 'Unit or class', 'Attributes'], [
            ['binary_sensor.thuis_waarschuwing', 'irm_kmi', 'off', 'safety', 'warnings, device_class, friendly_name'],
            ['sensor.buiten_pm25', '', '12', 'µg/m³ pm25', 'device_class, unit_of_measurement, friendly_name'],
            ['sensor.thuis_graspollen', '', 'none', 'enum', 'device_class, friendly_name'],
            ['weather.thuis', 'irm_kmi', 'rainy', '', 'temperature, supported_features, friendly_name'],
        ])
        ->expectsOutput('weather.thuis daily: 1 items, keys datetime, condition, temperature')
        ->expectsOutput('weather.thuis hourly: 1 items, keys datetime, condition, temperature')
        ->expectsOutputToContain('Found 4 relevant entities.')
        ->assertSuccessful();

    $inventory = json_decode(File::get($this->inventory), true);

    expect($inventory['config']['time_zone'])->toBe('Europe/Brussels')
        ->and($inventory['config'])->not->toHaveKey('components')
        ->and(array_column($inventory['services'], 'domain'))->toBe(['weather', 'irm_kmi'])
        ->and(array_keys($inventory['forecasts']['weather.thuis']))->toBe(['daily', 'hourly'])
        ->and($inventory['service_calls']['irm_kmi.get_forecasts_radar weather.thuis']['service_response']['weather.thuis']['forecast'])->toHaveCount(1)
        ->and(File::get($this->inventory))->not->toContain('secret-token');

    Http::assertNotSent(fn (Request $request) => ($request->data()['type'] ?? null) === 'twice_daily');
});

it('says what failed, without the token', function () {
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('inspect-home-assistant-weather')
        ->expectsOutput('Home Assistant refused the access token (HTTP 401). Make a new long lived access token and set HOME_ASSISTANT_TOKEN.')
        ->doesntExpectOutputToContain('secret-token')
        ->assertFailed();
});
