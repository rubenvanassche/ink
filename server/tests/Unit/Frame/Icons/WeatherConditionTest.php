<?php

use App\Frame\Icons\WeatherCondition;

it('names the icon after the condition', function () {
    expect(WeatherCondition::Rain->icon())->toBe('weather-rain')
        ->and(WeatherCondition::ClearNight->icon())->toBe('weather-clear-night');
});

it('maps every condition of a Home Assistant weather entity to an icon', function (string $condition, ?WeatherCondition $expected) {
    expect(WeatherCondition::fromHomeAssistant($condition))->toBe($expected);
})->with([
    ['sunny', WeatherCondition::Sunny],
    ['clear-night', WeatherCondition::ClearNight],
    ['partlycloudy', WeatherCondition::PartlyCloudy],
    ['cloudy', WeatherCondition::Cloudy],
    ['fog', WeatherCondition::Fog],
    ['rainy', WeatherCondition::Rain],
    ['pouring', WeatherCondition::Rain],
    ['snowy', WeatherCondition::Snow],
    ['snowy-rainy', WeatherCondition::Sleet],
    ['hail', WeatherCondition::Sleet],
    ['lightning', WeatherCondition::Thunderstorm],
    ['lightning-rainy', WeatherCondition::Thunderstorm],
    ['windy', WeatherCondition::Wind],
    ['windy-variant', WeatherCondition::Wind],
    ['exceptional', null],
    ['unknown', null],
]);

it('draws the moon instead of the sun at night, and showers as rain', function () {
    expect(WeatherCondition::Sunny->atNight())->toBe(WeatherCondition::ClearNight)
        ->and(WeatherCondition::PartlyCloudy->atNight())->toBe(WeatherCondition::PartlyCloudyNight)
        ->and(WeatherCondition::Showers->atNight())->toBe(WeatherCondition::Rain)
        ->and(WeatherCondition::Cloudy->atNight())->toBe(WeatherCondition::Cloudy);
});
