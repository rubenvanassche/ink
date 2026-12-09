<?php

use App\Weather\Actions\GatherWeatherAction;
use App\Weather\CurrentWeather;
use App\Weather\FakeWeatherSource;
use App\Weather\WeatherReport;
use App\Weather\WeatherSource;

beforeEach(function () {
    $this->travelTo(brussels('2027-03-16 14:55'));
});

function answering(?float $temperature, ?string $failure = null): FakeWeatherSource
{
    $source = new FakeWeatherSource($temperature === null ? null : new WeatherReport(now()->toImmutable(), new CurrentWeather($temperature)), $failure);

    app()->instance(WeatherSource::class, $source);

    return $source;
}

it('asks the source on a refresh and keeps the answer', function () {
    answering(7);

    expect(app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true)->current->temperature)->toBe(7.0)
        ->and(app(GatherWeatherAction::class)->stored()->current->temperature)->toBe(7.0)
        ->and(app(GatherWeatherAction::class)->lastError())->toBeNull();
});

it('does not ask the source without a refresh', function () {
    $source = answering(7);

    expect(app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00')))->toBeNull()
        ->and($source->calls)->toBe(0);
});

it('asks the source at most once in five minutes', function () {
    $source = answering(7);

    app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    $this->travelTo(brussels('2027-03-16 14:59'));
    app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    expect($source->calls)->toBe(1);

    $this->travelTo(brussels('2027-03-16 15:01'));
    app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    expect($source->calls)->toBe(2);
});

it('keeps the last good answer for three hours when the source fails, and keeps the error', function () {
    answering(7);
    app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    $this->travelTo(brussels('2027-03-16 16:55'));
    answering(null, 'Home Assistant at http://ha.test cannot be reached: timeout');

    expect(app(GatherWeatherAction::class)->execute(brussels('2027-03-16 17:00'), refresh: true)->current->temperature)->toBe(7.0)
        ->and(app(GatherWeatherAction::class)->lastError())->toBe(['message' => 'Home Assistant at http://ha.test cannot be reached: timeout', 'at' => '2027-03-16T15:55:00+00:00']);

    $this->travelTo(brussels('2027-03-16 17:55'));

    expect(app(GatherWeatherAction::class)->execute(brussels('2027-03-16 18:00'), refresh: true))->toBeNull();
});

it('follows the age of config.yaml', function () {
    answering(7);
    app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:00'), refresh: true);

    config(['frame.weather.max_age_minutes' => 30]);

    expect(app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:25')))->not->toBeNull()
        ->and(app(GatherWeatherAction::class)->execute(brussels('2027-03-16 15:30')))->toBeNull();
});
