<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* A maximum above `$aboveDegrees`, in the months of the drawing. */
class HotDay implements Occasion
{
    /** @param array<int, int> $months */
    public function __construct(
        protected float $aboveDegrees,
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

        return $weather->maxTemperature > $this->aboveDegrees;
    }

    public function description(): string
    {
        return "a maximum above {$this->aboveDegrees}°, ".MonthList::describe($this->months);
    }
}
