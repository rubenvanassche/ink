<?php

namespace App\Frame\Actions;

use App\Calendar\Actions\BuildCalendarAction;
use App\Device\Actions\ChooseFakeFrameContentAction;
use App\Device\DeviceFrames;
use App\Frame\Data\DateCardData;
use App\Frame\Data\FrameData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Models\DateCard;
use App\Models\DeviceRequest;
use App\Weather\Actions\GatherWeatherAction;
use Carbon\CarbonImmutable;

/*
 * Everything a device frame or the time travel page shows for one moment. This is the one
 * place that mixes real and fake data:
 *
 * - real: the six weeks of the calendar, the footer legend, the footer moment, the date card
 *   of the day and the band of widgets;
 * - fake: the photo, from ChooseFakeFrameContentAction, until milestone 8.
 *
 * A device frame asks for the weather (GatherWeatherAction), keeps the date card of its day
 * with the forecast of that day (KeepDateCardAction), gives the widgets of the previous device
 * frame the stability bonus and shows the battery widget from the last reported voltage. The
 * time travel page has no weather and no battery, never stores a card and shows the stored
 * card of a day when there is one; it replays a stored device frame itself.
 */
class GatherFrameDataAction
{
    public function __construct(
        protected ChooseFakeFrameContentAction $chooseFakeContent,
        protected BuildCalendarAction $buildCalendar,
        protected KeepDateCardAction $keepDateCard,
        protected ChooseDateCardAction $chooseDateCard,
        protected GatherWeatherAction $gatherWeather,
        protected GatherWidgetCandidatesAction $gatherWidgetCandidates,
        protected ChooseBandAction $chooseBand,
        protected DeviceFrames $deviceFrames,
    ) {}

    public function execute(CarbonImmutable $moment, bool $buttonPress = false, bool $forDevice = false): FrameData
    {
        $local = $moment->setTimezone(config('frame.schedule.timezone'));

        $weather = $forDevice ? $this->gatherWeather->execute($local, refresh: true) : null;

        $candidates = $this->chooseBand->execute(
            $this->gatherWidgetCandidates->execute(new WidgetContext($local, $weather, $forDevice ? $this->lastBatteryMv() : null)),
            $forDevice ? $this->previouslyShown($moment) : [],
        );

        $calendar = $this->buildCalendar->execute($moment);

        return new FrameData(
            slug: "live-{$local->format('Y-m-d-Hi')}",
            photo: $this->chooseFakeContent->execute($moment, $buttonPress)->photo,
            photoAlt: '',
            updatedAt: $local,
            dateCard: $forDevice ? $this->keepDateCard->execute($local, $weather?->dayWeather($local)) : $this->dateCard($local),
            widgets: collect(ChooseBandAction::columns($candidates))->map(fn (WidgetCandidateData $candidate) => $candidate->widget)->all(),
            days: $calendar->days,
            legend: $calendar->legend,
            candidates: $candidates,
            weatherReport: $weather,
        );
    }

    protected function dateCard(CarbonImmutable $day): DateCardData
    {
        return DateCard::forDay($day)?->card() ?? $this->chooseDateCard->execute($day)->card();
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

    protected function lastBatteryMv(): ?int
    {
        return DeviceRequest::query()
            ->whereNotNull('battery_mv')
            ->where('battery_mv', '>=', config('frame.battery.plausible_min_mv'))
            ->latest('requested_at')
            ->value('battery_mv');
    }
}
