<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/*
 * A personal date (from config.yaml, or a birthday of the contacts) that returns every year (`1950-01-20` or `01-20`). A date
 * on 29 February falls on 28 February in other years, as the birthdays in the calendar do.
 */
class AnnualDate implements Occasion
{
    public function __construct(
        protected int $month,
        protected int $day,
        protected string $label = '',
    ) {}

    public static function fromConfig(string $date, string $label = ''): self
    {
        $parts = array_map(intval(...), explode('-', $date));

        return new self($parts[count($parts) - 2], $parts[count($parts) - 1], $label);
    }

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        if ($this->month === 2 && $this->day === 29 && ! $day->isLeapYear()) {
            return $day->month === 2 && $day->day === 28;
        }

        return $day->month === $this->month && $day->day === $this->day;
    }

    public function description(): string
    {
        $date = CarbonImmutable::create(2000, $this->month, $this->day)->format('j F');

        return $this->label === '' ? $date : "{$this->label} ({$date})";
    }
}
