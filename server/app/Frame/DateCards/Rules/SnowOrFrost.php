<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* Snow in the forecast, or a maximum below `$belowDegrees`, in the months of the drawing. */
class SnowOrFrost implements Occasion
{
    /** @param array<int, int> $months */
    public function __construct(
        protected float $belowDegrees,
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

        return $weather->snowfallCm > 0 || $weather->maxTemperature < $this->belowDegrees;
    }

    public function description(): string
    {
        return "snow forecast, or a maximum below {$this->belowDegrees}°, ".MonthList::describe($this->months);
    }
}
