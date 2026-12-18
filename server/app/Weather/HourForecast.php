<?php

namespace App\Weather;

use App\Frame\Icons\WeatherCondition;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/*
 * The forecast of the hour that starts at `time`. Same units as DayForecast.
 */
class HourForecast extends Data
{
    public function __construct(
        public CarbonImmutable $time,
        public ?WeatherCondition $condition = null,
        public ?float $temperature = null,
        public ?float $precipitation = null,
        public ?float $windSpeed = null,
        public ?float $windGust = null,
        public ?float $windBearing = null,
        public ?float $uvIndex = null,
    ) {}
}
