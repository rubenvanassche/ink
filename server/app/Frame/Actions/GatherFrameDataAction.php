<?php

namespace App\Frame\Actions;

use App\Calendar\Actions\BuildCalendarAction;
use App\Device\Battery;
use App\Device\DeviceFrames;
use App\Frame\Data\DateCardData;
use App\Frame\Data\FrameData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\HomeAssistant\HomeAssistantGarbage;
use App\HomeAssistant\HomeAssistantGroceries;
use App\HomeAssistant\HomeAssistantWeather;
use App\Models\DateCard;
use App\Photos\Actions\ChooseFramePhotoAction;
use Carbon\CarbonImmutable;

/*
 * Everything one frame shows: calendar, date card, band and photo. A device frame also reads
 * Home Assistant, stores the date card of its day and gives the previous band its bonus; the
 * time travel page builds frames without any of that.
 */
class GatherFrameDataAction
{
    public function __construct(
        protected ChooseFramePhotoAction $choosePhoto,
        protected BuildCalendarAction $buildCalendar,
        protected KeepDateCardAction $keepDateCard,
        protected ChooseDateCardAction $chooseDateCard,
        protected HomeAssistantWeather $weather,
        protected HomeAssistantGroceries $groceries,
        protected HomeAssistantGarbage $garbage,
        protected Battery $battery,
        protected GatherWidgetCandidatesAction $gatherWidgetCandidates,
        protected ChooseBandAction $chooseBand,
        protected DeviceFrames $deviceFrames,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false, bool $forDevice = false): FrameData
    {
        $local = $moment->setTimezone(config('frame.schedule.timezone'));

        $weather = $forDevice ? $this->weather->fresh() : null;
        $groceries = $forDevice ? $this->groceries->fresh() : null;
        $garbage = $forDevice ? $this->garbage->fresh() : null;

        $candidates = $this->chooseBand->execute(
            $this->gatherWidgetCandidates->execute(new WidgetContext($local, $weather, $forDevice ? $this->battery->lastReportedMv() : null, $groceries, $garbage)),
            $forDevice ? $this->previouslyShown($moment) : [],
        );

        $calendar = $this->buildCalendar->execute($moment);

        return new FrameData(
            slug: "live-{$local->format('Y-m-d-Hi')}",
            photo: $this->choosePhoto->execute($moment, $buttonPress),
            photoAlt: '',
            updatedAt: $local,
            dateCard: $forDevice ? $this->keepDateCard->execute($local, $weather?->dayWeather($local)) : $this->dateCard($local),
            widgets: collect(ChooseBandAction::columns($candidates))->map(fn (WidgetCandidateData $candidate) => $candidate->widget)->all(),
            days: $calendar->days,
            legend: $calendar->legend,
            candidates: $candidates,
            weatherReport: $weather,
            groceryList: $groceries,
            garbageSchedule: $garbage,
        );
    }

    protected function dateCard(CarbonImmutable $day): DateCardData
    {
        return DateCard::forDay($day)?->card() ?? $this->chooseDateCard->execute($day);
    }

    /** @return array<int, WidgetKind> */
    protected function previouslyShown(CarbonImmutable $moment): array
    {
        return collect($this->deviceFrames->previousSnapshot($moment)?->candidates ?? [])
            ->filter(fn (WidgetCandidateData $candidate) => $candidate->shown)
            ->map(fn (WidgetCandidateData $candidate) => $candidate->kind)
            ->values()
            ->all();
    }
}
