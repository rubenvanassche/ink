<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* The `$nth` weekday (a Carbon constant, 0 is Sunday) of a month, such as the second Sunday of May. */
class NthWeekday implements Occasion
{
    public function __construct(
        protected int $nth,
        protected int $weekday,
        protected int $month,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        return $day->month === $this->month
            && $day->dayOfWeek === $this->weekday
            && intdiv($day->day - 1, 7) + 1 === $this->nth;
    }

    public function description(): string
    {
        $nth = ['first', 'second', 'third', 'fourth'][$this->nth - 1];
        $weekday = CarbonImmutable::create(2024, 1, 7)->addDays($this->weekday)->format('l');
        $month = CarbonImmutable::create(2000, $this->month, 1)->format('F');

        return "{$nth} {$weekday} of {$month}";
    }
}
