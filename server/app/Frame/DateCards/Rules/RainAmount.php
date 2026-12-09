<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* Rain forecast for the day from `$fromMm` up to (not including) `$belowMm`. */
class RainAmount implements Occasion
{
    public function __construct(
        protected float $fromMm,
        protected ?float $belowMm,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        if ($weather === null) {
            return false;
        }

        if ($weather->precipitationMm < $this->fromMm) {
            return false;
        }

        return $this->belowMm === null || $weather->precipitationMm < $this->belowMm;
    }

    public function description(): string
    {
        return $this->belowMm === null
            ? "from {$this->fromMm} mm of rain in the day"
            : "from {$this->fromMm} to {$this->belowMm} mm of rain in the day";
    }
}
