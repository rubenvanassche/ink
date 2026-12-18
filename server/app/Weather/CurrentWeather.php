<?php

namespace App\Weather;

use App\Frame\Icons\WeatherCondition;
use Spatie\LaravelData\Data;

/*
 * The weather now. Temperatures in degrees Celsius, wind in km/h, the bearing in degrees the
 * wind comes from.
 */
class CurrentWeather extends Data
{
    public function __construct(
        public ?float $temperature,
        public ?WeatherCondition $condition = null,
        public ?float $windSpeed = null,
        public ?float $windGust = null,
        public ?float $windBearing = null,
        public ?float $uvIndex = null,
    ) {}
}
