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
        $day = $moment->setTimezone(config('frame.schedule.timezone'))->startOfDay();

        $stored = DateCard::forDay($day)?->card();

        if ($stored !== null) {
            return $stored;
        }

        $card = $this->chooseDateCard->execute($day, $weather);

        DateCard::query()->updateOrCreate(['date' => $day->format('Y-m-d')], ['decoration' => $card->decoration]);

        return $card;
    }
}
