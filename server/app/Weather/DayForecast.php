<?php

namespace App\Weather;

use App\Frame\Data\DayWeatherData;
use App\Frame\Icons\WeatherCondition;
use Spatie\LaravelData\Data;

/*
 * The forecast of one local day (`2026-12-09`). Temperatures in degrees Celsius, rain in mm,
 * snow in cm, wind in km/h. A source without a snow amount leaves `snowfall` null; the
 * condition then tells whether snow falls.
 */
class DayForecast extends Data
{
    public function __construct(
        public string $date,
        public ?WeatherCondition $condition = null,
        public ?float $maxTemperature = null,
        public ?float $minTemperature = null,
        public ?float $precipitation = null,
        public ?float $snowfall = null,
        public ?float $windSpeed = null,
        public ?float $windBearing = null,
        public ?float $uvIndex = null,
    ) {}

    public function dayWeather(): ?DayWeatherData
    {
        if ($this->maxTemperature === null) {
            return null;
        }

        return new DayWeatherData(
            maxTemperature: $this->maxTemperature,
            precipitationMm: $this->precipitation ?? 0,
            snowfallCm: $this->snowfall ?? (in_array($this->condition, [WeatherCondition::Snow, WeatherCondition::Sleet], true) ? 1 : 0),
            windBeaufort: Beaufort::fromKilometresPerHour($this->windSpeed ?? 0),
        );
    }
}
