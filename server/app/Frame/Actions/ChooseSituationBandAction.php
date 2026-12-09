<?php

namespace App\Frame\Actions;

use App\Frame\Data\DateCardData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Widgets\BandSituation;

/*
 * The band an invented situation gets, with the date card its weather gives, for the band
 * preview. A situation brings its own birthdays, in place of those of config.yaml and the
 * contacts, and may ask for another rain bar length.
 */
class ChooseSituationBandAction
{
    public function __construct(
        protected GatherWidgetCandidatesAction $gatherWidgetCandidates,
        protected ChooseBandAction $chooseBand,
        protected ChooseDateCardAction $chooseDateCard,
    ) {}

    /** @return array{candidates: array<int, WidgetCandidateData>, dateCard: DateCardData} */
    public function execute(BandSituation $situation, ?int $rainBarMinutes = null): array
    {
        $original = [
            'frame.birthdays' => config('frame.birthdays'),
            'services.icloud.accounts' => config('services.icloud.accounts'),
            'frame.widgets.rain.bar_minutes' => config('frame.widgets.rain.bar_minutes'),
        ];

        config([
            'frame.birthdays' => $situation->birthdays,
            'services.icloud.accounts' => [],
            'frame.widgets.rain.bar_minutes' => $rainBarMinutes ?? config('frame.widgets.rain.bar_minutes'),
        ]);

        try {
            $candidates = $this->chooseBand->execute($this->gatherWidgetCandidates->execute($situation->context()), $situation->previous);
        } finally {
            config($original);
        }

        return [
            'candidates' => $candidates,
            'dateCard' => $this->chooseDateCard->execute($situation->moment, $situation->weather->dayWeather($situation->moment))->card(),
        ];
    }
}
