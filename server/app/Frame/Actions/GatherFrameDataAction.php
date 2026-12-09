<?php

namespace App\Frame\Actions;

use App\Calendar\Actions\BuildCalendarAction;
use App\Device\Actions\ChooseFakeFrameContentAction;
use App\Frame\Data\DateCardData;
use App\Frame\Data\FrameData;
use App\Frame\Scenarios\ScenarioRepository;
use Carbon\CarbonImmutable;

/*
 * Everything a device frame or the time travel page shows for one moment. This is the one
 * place that mixes real and fake data:
 *
 * - real: the six weeks of the calendar, the footer legend, the footer moment and a plain
 *   date card for the day (the date card rules come in milestone 5);
 * - fake: the photo and the widgets, from ChooseFakeFrameContentAction, until milestone 6
 *   (weather and widgets) and milestone 8 (photos).
 */
class GatherFrameDataAction
{
    public function __construct(
        protected ChooseFakeFrameContentAction $chooseFakeContent,
        protected ScenarioRepository $scenarios,
        protected BuildCalendarAction $buildCalendar,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false): FrameData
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
            dateCard: $this->plainDateCard($local),
            widgets: $fakeWidgets,
            days: $calendar->days,
            legend: $calendar->legend,
        );
    }

    protected function plainDateCard(CarbonImmutable $day): DateCardData
    {
        return new DateCardData(
            weekday: ['Maandag', 'Dinsdag', 'Woensdag', 'Donderdag', 'Vrijdag', 'Zaterdag', 'Zondag'][$day->dayOfWeekIso - 1],
            day: (string) $day->day,
            month: ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'][$day->month - 1],
            decoration: null,
        );
    }
}
