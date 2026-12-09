<?php

namespace App\Frame\Actions;

use App\Calendar\Actions\BuildCalendarAction;
use App\Device\Actions\ChooseFakeFrameContentAction;
use App\Frame\Data\DateCardData;
use App\Frame\Data\FrameData;
use App\Frame\Scenarios\ScenarioRepository;
use App\Models\DateCard;
use Carbon\CarbonImmutable;

/*
 * Everything a device frame or the time travel page shows for one moment. This is the one
 * place that mixes real and fake data:
 *
 * - real: the six weeks of the calendar, the footer legend, the footer moment and the date
 *   card of the day. A device frame keeps the card of its day (KeepDateCardAction); the time
 *   travel page shows the stored card of a day when there is one, and otherwise what the rules
 *   give, without storing it. There is no weather yet, so no weather card (milestone 6);
 * - fake: the photo and the widgets, from ChooseFakeFrameContentAction, until milestone 6
 *   (weather and widgets) and milestone 8 (photos).
 */
class GatherFrameDataAction
{
    public function __construct(
        protected ChooseFakeFrameContentAction $chooseFakeContent,
        protected ScenarioRepository $scenarios,
        protected BuildCalendarAction $buildCalendar,
        protected KeepDateCardAction $keepDateCard,
        protected ChooseDateCardAction $chooseDateCard,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false, bool $keepDateCard = false): FrameData
    {
        $local = $moment->setTimezone(config('frame.schedule.timezone'));

        $fake = $this->chooseFakeContent->execute($moment, $buttonPress);
        $fakeWidgets = $this->scenarios->find($fake->scenario)->widgets;

        $calendar = $this->buildCalendar->execute($moment);

        return new FrameData(
            slug: "live-{$local->format('Y-m-d-Hi')}",
            photo: $fake->photo,
            photoAlt: '',
            updatedAt: $local,
            dateCard: $keepDateCard ? $this->keepDateCard->execute($local) : $this->dateCard($local),
            widgets: $fakeWidgets,
            days: $calendar->days,
            legend: $calendar->legend,
        );
    }

    protected function dateCard(CarbonImmutable $day): DateCardData
    {
        return DateCard::forDay($day)?->card() ?? $this->chooseDateCard->execute($day)->card();
    }
}
