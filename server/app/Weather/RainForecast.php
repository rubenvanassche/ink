<?php

namespace App\Weather;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/*
 * Rain for the next hours in short steps, from a radar: each step starts at its time and lasts
 * `stepMinutes`.
 */
class RainForecast extends Data
{
    /** @param array<int, RainStep> $steps */
    public function __construct(
        public int $stepMinutes,
        public array $steps,
    ) {}

    /**
     * The steps that overlap the window from `$from` to `$until`.
     *
     * @return array<int, RainStep>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return collect($this->steps)
            ->filter(fn (RainStep $step) => $step->time->addMinutes($this->stepMinutes)->greaterThan($from) && $step->time->lessThan($until))
            ->values()
            ->all();
    }

    /*
     * Whether the steps reach `$until`, so the window is fully known.
     */
    public function covers(CarbonImmutable $from, CarbonImmutable $until): bool
    {
        $steps = $this->between($from, $until);

        if ($steps === []) {
            return false;
        }

        if ($steps[0]->time->greaterThan($from)) {
            return false;
        }

        return end($steps)->time->addMinutes($this->stepMinutes)->greaterThanOrEqualTo($until);
    }
}
