<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* The first day from Monday to Friday on or after a month and day. */
class FirstWeekdayFrom implements Occasion
{
    public function __construct(
        protected int $month,
        protected int $day,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        $first = $day->setDate($day->year, $this->month, $this->day);

        while ($first->isWeekend()) {
            $first = $first->addDay();
        }

        return $first->isSameDay($day);
    }

    public function description(): string
    {
        return 'first weekday on or after '.CarbonImmutable::create(2000, $this->month, $this->day)->format('j F');
    }
}
