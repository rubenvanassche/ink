<?php

namespace App\Weather\Enums;

/*
 * The scale an air quality sensor reports on (`weather.air_quality_scale`). The Lucht widget
 * works on the European Air Quality Index (0 to 100 and more), so every other scale is
 * converted here, in one place. A new integration with another scale is a new case.
 */
enum AirQualityScale: string
{
    /*
     * OpenWeatherMap's index: 1 good, 2 fair, 3 moderate, 4 poor, 5 very poor. Each step becomes
     * the middle of the European band with the same word.
     */
    case OpenWeatherMap = 'openweathermap';

    case European = 'european';

    public function toEuropeanIndex(float $value): ?int
    {
        return match ($this) {
            self::OpenWeatherMap => match ((int) $value == $value ? (int) $value : null) {
                1 => 10,
                2 => 30,
                3 => 50,
                4 => 70,
                5 => 90,
                default => null,
            },
            self::European => $value < 0 ? null : (int) round($value),
        };
    }
}
