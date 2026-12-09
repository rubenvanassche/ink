<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* `$days` days after another occasion, including that occasion's own changes per year. */
class DaysAfter implements Occasion
{
    public function __construct(
        protected Occasion $base,
        protected int $days,
        protected string $label,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        return $this->base->fallsOn($day->subDays($this->days), $weather);
    }

    public function description(): string
    {
        return $this->label;
    }
}
