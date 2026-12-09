<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* Every day from one month and day to another, both included. A range may run over New Year. */
class DateRange implements Occasion
{
    public function __construct(
        protected int $fromMonth,
        protected int $fromDay,
        protected int $toMonth,
        protected int $toDay,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        $date = $day->month * 100 + $day->day;
        $from = $this->fromMonth * 100 + $this->fromDay;
        $to = $this->toMonth * 100 + $this->toDay;

        if ($from <= $to) {
            return $date >= $from && $date <= $to;
        }

        return $date >= $from || $date <= $to;
    }

    public function description(): string
    {
        $from = CarbonImmutable::create(2000, $this->fromMonth, $this->fromDay)->format('j F');
        $to = CarbonImmutable::create(2000, $this->toMonth, $this->toDay)->format('j F');

        return "{$from} to {$to}";
    }
}
