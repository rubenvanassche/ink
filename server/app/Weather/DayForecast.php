<?php

namespace App\Weather;

use App\Frame\Data\DayWeatherData;
use App\Frame\Icons\WeatherCondition;
use Spatie\LaravelData\Data;

/* The forecast of one local day (`2026-12-09`), in degrees Celsius, mm and km/h. */
class DayForecast extends Data
{
    public function __construct(
        public string $date,
        public ?WeatherCondition $condition = null,
        public ?float $maxTemperature = null,
        public ?float $minTemperature = null,
        public ?float $precipitation = null,
        public ?float $windSpeed = null,
    ) {}

    public function dayWeather(): ?DayWeatherData
    {
        if ($this->maxTemperature === null) {
            return null;
        }

        return new DayWeatherData(
            maxTemperature: $this->maxTemperature,
            precipitationMm: $this->precipitation ?? 0,
            snowfallCm: in_array($this->condition, [WeatherCondition::Snow, WeatherCondition::Sleet], true) ? 1 : 0,
            windBeaufort: Beaufort::fromKilometresPerHour($this->windSpeed ?? 0),
        );
    }
}
