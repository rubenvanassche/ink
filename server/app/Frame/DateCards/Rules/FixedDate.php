<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

class FixedDate implements Occasion
{
    public function __construct(
        protected int $month,
        protected int $day,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        return $day->month === $this->month && $day->day === $this->day;
    }

    public function description(): string
    {
        return CarbonImmutable::create(2000, $this->month, $this->day)->format('j F');
    }
}
