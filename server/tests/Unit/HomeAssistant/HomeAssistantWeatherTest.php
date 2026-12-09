<?php

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Icons\WeatherCondition;
use App\HomeAssistant\HomeAssistantWeather;
use App\Weather\Enums\Plant;
use App\Weather\Enums\WarningLevel;
use App\Weather\Enums\WarningType;
use App\Weather\WeatherSourceException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * The answers have the shape Home Assistant 2026.12.1 gave with the irm_kmi and Met.no
 * integrations; the values and the entity names are invented.
 */
beforeEach(function () {
    Http::preventStrayRequests();

    config([
        'services.home_assistant' => ['url' => 'http://ha.test:8123', 'token' => 'secret-token', 'timeout' => 5],
        'frame.weather' => [
            'entity' => 'weather.thuis',
            'rain_entity' => 'weather.thuis',
            'warning_entity' => 'binary_sensor.thuis_waarschuwing',
            'uv_entity' => 'weather.forecast_thuis',
            'pollen' => [
                ['plant' => 'gras', 'entity' => 'sensor.thuis_graspollen'],
                ['plant' => 'berk', 'entity' => 'sensor.thuis_berkenpollen'],
                ['plant' => 'eik', 'entity' => 'sensor.thuis_eikenpollen'],
            ],
            'max_age_minutes' => 180,
        ],
    ]);
});

function kmiState(array $attributes = []): array
{
    return [
        'entity_id' => 'weather.thuis',
        'state' => 'partlycloudy',
        'attributes' => [
            'temperature_unit' => '°C',
            'pressure_unit' => 'hPa',
            'wind_speed_unit' => 'km/h',
            'visibility_unit' => 'km',
            'precipitation_unit' => 'mm',
            'temperature' => 6,
            'pressure' => 1012,
            'wind_bearing' => 225,
            'wind_speed' => 24,
            'attribution' => 'Weather data from the Royal Meteorological Institute of Belgium meteo.be',
            'friendly_name' => 'Thuis',
            'supported_features' => 7,
            ...$attributes,
        ],
    ];
}

function forecastAnswer(string $entity, array $items): array
{
    return ['changed_states' => [], 'service_response' => [$entity => ['forecast' => $items]]];
}

function fakeHomeAssistantWeather(array $overrides = []): void
{
    Http::fake(fn (Request $request) => match (true) {
        str_ends_with($request->url(), '/api/states/weather.thuis') => Http::response($overrides['state'] ?? kmiState()),
        str_ends_with($request->url(), '/api/states/weather.forecast_thuis') => Http::response(['entity_id' => 'weather.forecast_thuis', 'state' => 'cloudy', 'attributes' => ['uv_index' => 1.2, 'supported_features' => 3]]),
        str_ends_with($request->url(), '/api/states/binary_sensor.thuis_waarschuwing') => Http::response($overrides['warnings'] ?? ['entity_id' => 'binary_sensor.thuis_waarschuwing', 'state' => 'off', 'attributes' => ['warnings' => [], 'device_class' => 'safety']]),
        str_ends_with($request->url(), '/api/states/sensor.thuis_graspollen') => Http::response(['state' => 'red', 'attributes' => ['options' => ['green', 'yellow', 'orange', 'red', 'purple', 'active', 'none'], 'device_class' => 'enum']]),
        str_ends_with($request->url(), '/api/states/sensor.thuis_berkenpollen') => Http::response(['state' => 'none', 'attributes' => ['device_class' => 'enum']]),
        str_ends_with($request->url(), '/api/states/sensor.thuis_eikenpollen') => Http::response('', 404),
        str_ends_with($request->url(), '/api/states/sensor.thuis_luchtkwaliteitsindex') => $overrides['air_quality'] ?? Http::response(['entity_id' => 'sensor.thuis_luchtkwaliteitsindex', 'state' => '4', 'attributes' => ['state_class' => 'measurement', 'attribution' => 'Data provided by OpenWeatherMap', 'device_class' => 'aqi', 'friendly_name' => 'OpenWeatherMap Luchtkwaliteitsindex']]),
        str_ends_with($request->url(), '/api/states/sensor.thuis_windvlaagsnelheid') => $overrides['gust'] ?? Http::response(['entity_id' => 'sensor.thuis_windvlaagsnelheid', 'state' => '61.2', 'attributes' => ['state_class' => 'measurement', 'unit_of_measurement' => 'km/h', 'attribution' => 'Data provided by OpenWeatherMap', 'device_class' => 'wind_speed', 'friendly_name' => 'OpenWeatherMap Windvlaagsnelheid']]),
        str_contains($request->url(), '/api/services/irm_kmi/get_forecasts_radar') => $overrides['radar'] ?? Http::response(forecastAnswer('weather.thuis', [
            ['datetime' => '2027-03-16T15:00:00+01:00', 'precipitation' => 0, 'rain_forecast_max' => 0, 'rain_forecast_min' => 0, 'might_rain' => false, 'unit' => 'mm/h'],
            ['datetime' => '2027-03-16T15:10:00+01:00', 'precipitation' => 1.5, 'rain_forecast_max' => 2, 'rain_forecast_min' => 1, 'might_rain' => true, 'unit' => 'mm/h'],
            ['datetime' => '2027-03-16T15:20:00+01:00', 'precipitation' => 0.4, 'rain_forecast_max' => 1, 'rain_forecast_min' => 0, 'might_rain' => true, 'unit' => 'mm/h'],
        ])),
        $request->url() === 'http://ha.test:8123/api/services/weather/get_forecasts?return_response' => Http::response(match ([$request['entity_id'], $request['type']]) {
            ['weather.thuis', 'daily'] => forecastAnswer('weather.thuis', [
                ['datetime' => '2027-03-16', 'condition' => 'rainy', 'condition_2' => 'pouring', 'condition_evol' => 'one_way', 'precipitation_probability' => 90, 'wind_bearing' => 225, 'is_daytime' => true, 'text' => 'Regen.', 'sunrise' => '2027-03-16T06:58:00+01:00', 'sunset' => '2027-03-16T18:47:00+01:00', 'temperature' => 9, 'templow' => 4, 'wind_speed' => 25, 'precipitation' => 11],
                ['datetime' => '2027-03-17', 'condition' => 'snowy-rainy', 'condition_2' => null, 'condition_evol' => 'stable', 'precipitation_probability' => 50, 'wind_bearing' => 315, 'is_daytime' => true, 'text' => 'Natte sneeuw.', 'sunrise' => '2027-03-17T06:56:00+01:00', 'sunset' => '2027-03-17T18:49:00+01:00', 'temperature' => 3, 'templow' => -1, 'wind_speed' => 15, 'precipitation' => 2],
            ]),
            ['weather.thuis', 'hourly'] => forecastAnswer('weather.thuis', [
                ['datetime' => '2027-03-16T15:00:00+01:00', 'condition' => 'rainy', 'precipitation_probability' => 80, 'wind_bearing' => 225, 'is_daytime' => true, 'temperature' => 7, 'pressure' => 1012, 'wind_speed' => 26, 'precipitation' => 1.2],
                ['datetime' => '2027-03-16T16:00:00+01:00', 'condition' => 'lightning-rainy', 'precipitation_probability' => 80, 'wind_bearing' => 230, 'is_daytime' => true, 'temperature' => 6, 'pressure' => 1011, 'wind_speed' => 31, 'precipitation' => 3],
            ]),
            ['weather.forecast_thuis', 'hourly'] => forecastAnswer('weather.forecast_thuis', [
                ['condition' => 'cloudy', 'datetime' => '2027-03-16T14:00:00+00:00', 'wind_bearing' => 220.1, 'cloud_coverage' => 100, 'uv_index' => 1.5, 'temperature' => 7.2, 'wind_speed' => 25.2, 'precipitation' => 0.8, 'humidity' => 91],
                ['condition' => 'rainy', 'datetime' => '2027-03-16T15:00:00+00:00', 'wind_bearing' => 228.4, 'cloud_coverage' => 100, 'uv_index' => 0.9, 'temperature' => 6.1, 'wind_speed' => 27.0, 'precipitation' => 2.1, 'humidity' => 94],
            ]),
        }),
    });
}

it('reads the current weather, the daily and the hourly forecast', function () {
    fakeHomeAssistantWeather();

    $report = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'));

    expect($report->fetchedAt->toIso8601String())->toBe('2027-03-16T15:00:00+01:00')
        ->and($report->current->temperature)->toBe(6.0)
        ->and($report->current->condition)->toBe(WeatherCondition::PartlyCloudy)
        ->and($report->current->windSpeed)->toBe(24.0)
        ->and($report->current->windBearing)->toBe(225.0)
        ->and($report->current->windGust)->toBeNull()
        ->and($report->current->uvIndex)->toBe(1.2)
        ->and(collect($report->days)->map(fn ($day) => [$day->date, $day->condition, $day->maxTemperature, $day->minTemperature, $day->precipitation, $day->windSpeed])->all())->toBe([
            ['2027-03-16', WeatherCondition::Rain, 9.0, 4.0, 11.0, 25.0],
            ['2027-03-17', WeatherCondition::Sleet, 3.0, -1.0, 2.0, 15.0],
        ])
        ->and(collect($report->hours)->map(fn ($hour) => [$hour->time->format('Y-m-d H:i'), $hour->condition, $hour->temperature, $hour->precipitation, $hour->uvIndex])->all())->toBe([
            ['2027-03-16 15:00', WeatherCondition::Rain, 7.0, 1.2, 1.5],
            ['2027-03-16 16:00', WeatherCondition::Thunderstorm, 6.0, 3.0, 0.9],
        ])
        ->and($report->airQualityIndex)->toBeNull()
        ->and($report->problems)->toBe(['Pollen: Home Assistant answered HTTP 404 for /api/states/sensor.thuis_eikenpollen.']);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/weather/get_forecasts?return_response'
        && $request->method() === 'POST'
        && $request->data() === ['entity_id' => 'weather.thuis', 'type' => 'daily']);
});

it('reads the rain radar in steps of 10 minutes', function () {
    fakeHomeAssistantWeather();

    $rain = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->rain;

    expect($rain->stepMinutes)->toBe(10)
        ->and(collect($rain->steps)->map(fn ($step) => [$step->time->format('H:i'), $step->intensity])->all())->toBe([['15:00', 0.0], ['15:10', 1.5], ['15:20', 0.4]]);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://ha.test:8123/api/services/irm_kmi/get_forecasts_radar?return_response'
        && $request->data() === ['entity_id' => 'weather.thuis']);
});

it('reads a radar answer as a bare list in mm per 10 minutes, as the irm_kmi source code allows', function () {
    fakeHomeAssistantWeather(['radar' => Http::response(['changed_states' => [], 'service_response' => [
        ['datetime' => '2027-03-16T15:00:00+01:00', 'native_precipitation' => 0.5, 'unit' => 'mm/10min'],
        ['datetime' => '2027-03-16T15:10:00+01:00', 'native_precipitation' => 0, 'unit' => 'mm/10min'],
    ]])]);

    $rain = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->rain;

    expect(collect($rain->steps)->map(fn ($step) => $step->intensity)->all())->toBe([3.0, 0.0]);
});

it('leaves the rain unknown when the radar fails, and says why', function () {
    fakeHomeAssistantWeather(['radar' => Http::response('', 500)]);

    $report = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'));

    expect($report->rain)->toBeNull()
        ->and($report->current->temperature)->toBe(6.0)
        ->and($report->problems)->toContain('Rain radar: Home Assistant answered HTTP 500 for /api/services/irm_kmi/get_forecasts_radar?return_response.');
});

it('reads the KMI warnings with their level, type and period', function () {
    fakeHomeAssistantWeather(['warnings' => ['state' => 'on', 'attributes' => ['warnings' => [
        ['slug' => 'wind', 'id' => 0, 'level' => 2, 'friendly_name' => 'Wind', 'text' => 'Zware windstoten.', 'starts_at' => '2027-03-16T12:00:00+01:00', 'ends_at' => '2027-03-17T03:00:00+01:00', 'is_active' => true],
        ['slug' => 'thunder_wind_rain', 'id' => 12, 'level' => 1, 'friendly_name' => 'Thunder, wind, rain', 'text' => '', 'starts_at' => '2027-03-16T18:00:00+01:00', 'ends_at' => null, 'is_active' => false],
        ['slug' => 'tsunami', 'id' => 99, 'level' => 3, 'starts_at' => '2027-03-17T06:00:00+01:00', 'ends_at' => '2027-03-17T08:00:00+01:00'],
        ['slug' => 'fog', 'level' => 0, 'starts_at' => '2027-03-16T06:00:00+01:00'],
    ]]]]);

    $warnings = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->warnings;

    expect(collect($warnings)->map(fn ($warning) => [$warning->level, $warning->type, $warning->from->format('d H:i'), $warning->until?->format('d H:i')])->all())->toBe([
        [WarningLevel::Orange, WarningType::Wind, '16 12:00', '17 03:00'],
        [WarningLevel::Yellow, WarningType::Thunder, '16 18:00', null],
        [WarningLevel::Red, WarningType::Other, '17 06:00', '17 08:00'],
    ]);
});

it('reads the pollen colours of the KMI as levels', function () {
    fakeHomeAssistantWeather();

    $pollen = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->pollen;

    expect(collect($pollen)->map(fn ($reading) => [$reading->plant, $reading->level])->all())->toBe([
        [Plant::Grass, PollenLevel::High],
        [Plant::Birch, null],
    ]);
});

it('converts other units to degrees Celsius, km/h and mm', function () {
    fakeHomeAssistantWeather(['state' => kmiState(['temperature_unit' => '°F', 'wind_speed_unit' => 'm/s', 'temperature' => 50, 'wind_speed' => 10, 'wind_gust_speed' => 20])]);

    $current = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->current;

    expect($current->temperature)->toBe(10.0)
        ->and($current->windSpeed)->toBe(36.0)
        ->and($current->windGust)->toBe(72.0);
});

it('asks nothing of the optional parts that config.yaml leaves out', function () {
    config(['frame.weather.rain_entity' => null, 'frame.weather.warning_entity' => null, 'frame.weather.uv_entity' => null, 'frame.weather.pollen' => []]);

    fakeHomeAssistantWeather();

    $report = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'));

    expect($report->rain)->toBeNull()
        ->and($report->warnings)->toBeNull()
        ->and($report->pollen)->toBeNull()
        ->and($report->hours[0]->uvIndex)->toBeNull();

    Http::assertSentCount(3);
});

it('fails when the weather entity is not set or does not answer', function () {
    config(['frame.weather.entity' => null]);

    expect(fn () => app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00')))
        ->toThrow(WeatherSourceException::class, 'weather.entity is not set in config.yaml, so the frame has no weather.');

    config(['frame.weather.entity' => 'weather.thuis']);

    Http::fake(['*' => Http::response('', 404)]);

    expect(fn () => app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00')))
        ->toThrow(WeatherSourceException::class, 'Home Assistant answered HTTP 404 for /api/states/weather.thuis.');
});

describe('air quality and gusts of OpenWeatherMap', function () {
    beforeEach(function () {
        config([
            'frame.weather.air_quality_entity' => 'sensor.thuis_luchtkwaliteitsindex',
            'frame.weather.air_quality_scale' => 'openweathermap',
            'frame.weather.gust_entity' => 'sensor.thuis_windvlaagsnelheid',
        ]);
    });

    it('converts the index of OpenWeatherMap to the European scale and reads the gust now', function () {
        fakeHomeAssistantWeather();

        $report = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'));

        expect($report->airQualityIndex)->toBe(70)
            ->and($report->current->windGust)->toBe(61.2);
    });

    it('converts every step of the OpenWeatherMap index', function (string $state, ?int $index) {
        fakeHomeAssistantWeather(['air_quality' => Http::response(['state' => $state, 'attributes' => ['device_class' => 'aqi']])]);

        expect(app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->airQualityIndex)->toBe($index);
    })->with([
        ['1', 10], ['2', 30], ['3', 50], ['4', 70], ['5', 90], ['6', null], ['2.5', null], ['unknown', null], ['unavailable', null],
    ]);

    it('takes a European index as it is', function () {
        config(['frame.weather.air_quality_scale' => 'european']);

        fakeHomeAssistantWeather(['air_quality' => Http::response(['state' => '64.6', 'attributes' => ['device_class' => 'aqi']])]);

        expect(app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->airQualityIndex)->toBe(65);
    });

    it('has no gust when OpenWeatherMap leaves it out', function () {
        fakeHomeAssistantWeather(['gust' => Http::response(['state' => 'unknown', 'attributes' => ['unit_of_measurement' => 'km/h']])]);

        $report = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'));

        expect($report->current->windGust)->toBeNull()
            ->and($report->problems)->toBe(['Pollen: Home Assistant answered HTTP 404 for /api/states/sensor.thuis_eikenpollen.']);
    });

    it('converts a gust in another unit to km/h', function () {
        fakeHomeAssistantWeather(['gust' => Http::response(['state' => '10', 'attributes' => ['unit_of_measurement' => 'm/s']])]);

        expect(app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->current->windGust)->toBe(36.0);
    });

    it('reads the gust attribute of a weather entity', function () {
        config(['frame.weather.gust_entity' => 'weather.forecast_thuis']);

        fakeHomeAssistantWeather();

        expect(app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'))->current->windGust)->toBeNull();
    });

    it('leaves air quality and gusts unknown when their sensors fail, and says why', function () {
        fakeHomeAssistantWeather(['air_quality' => Http::response('', 404), 'gust' => Http::response('', 500)]);

        $report = app(HomeAssistantWeather::class)->report(brussels('2027-03-16 15:00'));

        expect($report->airQualityIndex)->toBeNull()
            ->and($report->current->windGust)->toBeNull()
            ->and($report->problems)->toContain('Air quality: Home Assistant answered HTTP 404 for /api/states/sensor.thuis_luchtkwaliteitsindex.')
            ->and($report->problems)->toContain('Wind gusts: Home Assistant answered HTTP 500 for /api/states/sensor.thuis_windvlaagsnelheid.');
    });
});
