<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

/*
 * The forecast of one day as the date card rules read it. Real weather arrives in milestone 6;
 * until then the scenarios, the year page and the tests supply it.
 */
class DayWeatherData extends Data
{
    public function __construct(
        public float $maxTemperature,
        public float $precipitationMm,
        public float $snowfallCm,
        public int $windBeaufort,
    ) {}
}
