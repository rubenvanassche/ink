<?php

use App\Frame\Icons\WeatherCondition;

it('maps every WMO weather code group to a condition', function (array $codes, WeatherCondition $day, WeatherCondition $night) {
    foreach ($codes as $code) {
        expect(WeatherCondition::fromWmoCode($code))->toBe($day)
            ->and(WeatherCondition::fromWmoCode($code, isDay: false))->toBe($night);
    }
})->with([
    'clear' => [[0], WeatherCondition::Sunny, WeatherCondition::ClearNight],
    'mainly clear, partly cloudy' => [[1, 2], WeatherCondition::PartlyCloudy, WeatherCondition::PartlyCloudyNight],
    'overcast' => [[3], WeatherCondition::Cloudy, WeatherCondition::Cloudy],
    'fog' => [[45, 48], WeatherCondition::Fog, WeatherCondition::Fog],
    'drizzle' => [[51, 53, 55], WeatherCondition::Drizzle, WeatherCondition::Drizzle],
    'freezing drizzle and rain' => [[56, 57, 66, 67], WeatherCondition::Sleet, WeatherCondition::Sleet],
    'rain' => [[61, 63, 65], WeatherCondition::Rain, WeatherCondition::Rain],
    'snow and snow showers' => [[71, 73, 75, 77, 85, 86], WeatherCondition::Snow, WeatherCondition::Snow],
    'rain showers' => [[80, 81, 82], WeatherCondition::Showers, WeatherCondition::Rain],
    'thunderstorm' => [[95, 96, 99], WeatherCondition::Thunderstorm, WeatherCondition::Thunderstorm],
]);

it('returns null for an unknown code', function () {
    expect(WeatherCondition::fromWmoCode(42))->toBeNull();
});

it('names the icon after the condition', function () {
    expect(WeatherCondition::Rain->icon())->toBe('weather-rain')
        ->and(WeatherCondition::ClearNight->icon())->toBe('weather-clear-night');
});
