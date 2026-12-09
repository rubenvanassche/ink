<?php

namespace App\Frame\Actions;

use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\DateCardChoice;
use App\Frame\DateCards\DateCardRule;
use App\Frame\DateCards\DateCardRules;
use Carbon\CarbonImmutable;

/*
 * The card the rules give a local day, with the weather of that day or without it. This only
 * decides: KeepDateCardAction stores the card of a device frame.
 */
class ChooseDateCardAction
{
    public function __construct(protected DateCardRules $rules) {}

    public function execute(CarbonImmutable $day, ?DayWeatherData $weather = null): DateCardChoice
    {
        $day = $day->setTimezone(config('frame.schedule.timezone'))->startOfDay();

        $candidates = collect($this->rules->all())
            ->filter(fn (DateCardRule $rule) => $rule->appliesOn($day, $weather))
            ->values()
            ->all();

        return new DateCardChoice($day, $candidates);
    }
}
