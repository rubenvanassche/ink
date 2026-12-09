<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* The day the clock moves, from the rules of the timezone itself (in Europe the last Sunday of March and of October). */
class ClockChange implements Occasion
{
    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        $start = $day->startOfDay();

        return $start->getOffset() !== $start->addDay()->startOfDay()->getOffset();
    }

    public function description(): string
    {
        return 'the day summer or winter time starts, from the timezone';
    }
}
