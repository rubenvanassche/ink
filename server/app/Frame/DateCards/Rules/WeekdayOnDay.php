<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* A weekday (a Carbon constant, 0 is Sunday) that falls on a day of the month, in any month: Friday the 13th. */
class WeekdayOnDay implements Occasion
{
    public function __construct(
        protected int $weekday,
        protected int $day,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        return $day->dayOfWeek === $this->weekday && $day->day === $this->day;
    }

    public function description(): string
    {
        return CarbonImmutable::create(2024, 1, 7)->addDays($this->weekday)->format('l')." the {$this->day}th, every time";
    }
}
