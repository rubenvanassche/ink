<?php

namespace App\Frame\Actions;

use App\Frame\Data\DateCardData;
use App\Frame\Data\DayWeatherData;
use App\Models\DateCard;
use Carbon\CarbonImmutable;

/*
 * One card per day: the first device render of a local day chooses the card and stores it,
 * every later render of that day (a button press included) shows the stored card, so the card
 * never changes during the day when the forecast or config.yaml changes.
 */
class KeepDateCardAction
{
    public function __construct(protected ChooseDateCardAction $chooseDateCard) {}

    public function execute(CarbonImmutable $moment, ?DayWeatherData $weather = null): DateCardData
    {
        $choice = $this->chooseDateCard->execute($moment, $weather);

        DateCard::query()->insertOrIgnore([
            'date' => $choice->day->format('Y-m-d'),
            'decoration' => $choice->decoration()?->value,
            'rule' => $choice->ruleName(),
            'priority' => $choice->priority(),
            'weather' => $weather?->toJson(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DateCard::forDay($choice->day)->card();
    }
}
