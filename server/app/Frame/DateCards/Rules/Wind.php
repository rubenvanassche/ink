<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* Wind from `$fromBeaufort` in the forecast, in the months of the drawing. */
class Wind implements Occasion
{
    /** @param array<int, int> $months */
    public function __construct(
        protected int $fromBeaufort,
        protected array $months,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        if ($weather === null) {
            return false;
        }

        if (! in_array($day->month, $this->months, true)) {
            return false;
        }

        return $weather->windBeaufort >= $this->fromBeaufort;
    }

    public function description(): string
    {
        return "wind from {$this->fromBeaufort} Beaufort, ".MonthList::describe($this->months);
    }
}
