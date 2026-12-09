<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/*
 * A calculated occasion that config.yaml may move in a given year (`date_cards.moved`): in a
 * year with a moved date only that date applies, in other years the calculation.
 */
class MovedPerYear implements Occasion
{
    /** @param array<int, string> $moved the moved date (Y-m-d) by year */
    public function __construct(
        protected Occasion $calculated,
        protected array $moved,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        if (! isset($this->moved[$day->year])) {
            return $this->calculated->fallsOn($day, $weather);
        }

        return $day->format('Y-m-d') === $this->moved[$day->year];
    }

    public function description(): string
    {
        if ($this->moved === []) {
            return $this->calculated->description();
        }

        return "{$this->calculated->description()}; moved in config.yaml: ".implode(', ', $this->moved);
    }
}
