<?php

namespace App\Frame\DateCards;

use App\Frame\Data\DayWeatherData;

/*
 * A forecast for each weather card, just over its threshold in config.yaml, so the year page
 * can show what a day would get with that weather.
 */
enum WeatherSample: string
{
    case Snow = 'snow';
    case LightRain = 'light-rain';
    case Rain = 'rain';
    case HeavyRain = 'heavy-rain';
    case AutumnWind = 'autumn-wind';
    case Hot = 'hot';

    public function label(): string
    {
        return match ($this) {
            self::Snow => 'Snow',
            self::LightRain => 'Light rain',
            self::Rain => 'Rain',
            self::HeavyRain => 'Heavy rain',
            self::AutumnWind => 'Strong wind',
            self::Hot => 'Hot',
        };
    }

    public function forecast(): DayWeatherData
    {
        $thresholds = config('frame.date_cards.weather');

        return match ($this) {
            self::Snow => new DayWeatherData(maxTemperature: $thresholds['frost_below_degrees'] - 2, precipitationMm: 2, snowfallCm: 3, windBeaufort: 3),
            self::LightRain => new DayWeatherData(maxTemperature: 12, precipitationMm: $thresholds['light_rain_mm'], snowfallCm: 0, windBeaufort: 3),
            self::Rain => new DayWeatherData(maxTemperature: 12, precipitationMm: $thresholds['rain_mm'], snowfallCm: 0, windBeaufort: 3),
            self::HeavyRain => new DayWeatherData(maxTemperature: 12, precipitationMm: $thresholds['heavy_rain_mm'], snowfallCm: 0, windBeaufort: 3),
            self::AutumnWind => new DayWeatherData(maxTemperature: 12, precipitationMm: 0, snowfallCm: 0, windBeaufort: $thresholds['autumn_wind_beaufort']),
            self::Hot => new DayWeatherData(maxTemperature: $thresholds['hot_above_degrees'] + 3, precipitationMm: 0, snowfallCm: 0, windBeaufort: 2),
        };
    }
}
