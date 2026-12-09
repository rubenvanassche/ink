<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/*
 * When a date card applies: a rule type of App\Frame\DateCards\DateCardRules. `$day` is a
 * local day at midnight in the timezone of the schedule. `$weather` is the forecast of that
 * day, or null when there is none (then no weather card applies).
 */
interface Occasion
{
    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool;

    /* The rule in a few English words, for the year page. */
    public function description(): string;
}
