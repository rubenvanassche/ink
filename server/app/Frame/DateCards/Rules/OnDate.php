<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* One date in one year, from config.yaml. */
class OnDate implements Occasion
{
    public function __construct(protected string $date) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        return $day->format('Y-m-d') === $this->date;
    }

    public function description(): string
    {
        return "{$this->date}, forced in config.yaml";
    }
}
