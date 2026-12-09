<?php

namespace App\Http\Controllers;

use App\Frame\Actions\ChooseSituationBandAction;
use App\Frame\Actions\GatherWidgetCandidatesAction;
use App\Frame\Data\RenderSettingsData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\BandSituation;
use App\Frame\Widgets\BandSituations;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * The bands of the invented situations at 1:1, in the frame's own stylesheet, with the
 * scores of every candidate. /preview/bands shows this page in a frame; Chrome can take a full
 * page screenshot of it.
 */
class BandsController extends Controller
{
    public function index(
        Request $request,
        BandSituations $situations,
        ChooseSituationBandAction $chooseSituationBand,
        GatherWidgetCandidatesAction $gatherWidgetCandidates,
    ): View {
        return view('bands.index', [
            'settings' => RenderSettingsData::fromRequest($request),
            'bands' => collect($situations->all())->map(fn (BandSituation $situation) => [
                'situation' => $situation,
                ...$chooseSituationBand->execute($situation),
            ]),
            'rainOptions' => collect([10, 15])->mapWithKeys(fn (int $minutes) => [
                $minutes => $chooseSituationBand->execute($situations->find('zware-regen'), $minutes),
            ]),
            'barMinutes' => (int) config('frame.widgets.rain.bar_minutes'),
            'rainExamples' => $this->widgets($situations->rainExamples(), $gatherWidgetCandidates, WidgetKind::Rain),
            'pollenExamples' => $this->pollenExamples($situations, $gatherWidgetCandidates),
            'groceryExamples' => $this->candidates($situations->groceryExamples(), $gatherWidgetCandidates, WidgetKind::Groceries),
            'garbageExamples' => $this->garbageExamples($situations, $gatherWidgetCandidates),
            'garbageTimeline' => $this->candidates($situations->garbageTimeline(), $gatherWidgetCandidates, WidgetKind::Garbage),
        ]);
    }

    /**
     * Every level, also the two under the bound of config.yaml.
     *
     * @return array<string, WidgetData>
     */
    protected function pollenExamples(BandSituations $situations, GatherWidgetCandidatesAction $gatherWidgetCandidates): array
    {
        $bound = config('frame.widgets.pollen.from_level');

        config(['frame.widgets.pollen.from_level' => 'laag']);

        try {
            return $this->widgets($situations->pollenExamples(), $gatherWidgetCandidates, WidgetKind::Pollen);
        } finally {
            config(['frame.widgets.pollen.from_level' => $bound]);
        }
    }

    /**
     * Every type, also those `garbage.ignore` leaves out.
     *
     * @return array<string, ?WidgetCandidateData>
     */
    protected function garbageExamples(BandSituations $situations, GatherWidgetCandidatesAction $gatherWidgetCandidates): array
    {
        $ignored = config('frame.garbage.ignore');

        config(['frame.garbage.ignore' => []]);

        try {
            return $this->candidates($situations->garbageExamples(), $gatherWidgetCandidates, WidgetKind::Garbage);
        } finally {
            config(['frame.garbage.ignore' => $ignored]);
        }
    }

    /**
     * @param  array<string, WidgetContext>  $contexts
     * @return array<string, ?WidgetCandidateData>
     */
    protected function candidates(array $contexts, GatherWidgetCandidatesAction $gatherWidgetCandidates, WidgetKind $kind): array
    {
        return collect($contexts)
            ->map(fn (WidgetContext $context) => collect($gatherWidgetCandidates->execute($context))->firstWhere('kind', $kind))
            ->all();
    }

    /**
     * @param  array<string, WidgetContext>  $contexts
     * @return array<string, WidgetData>
     */
    protected function widgets(array $contexts, GatherWidgetCandidatesAction $gatherWidgetCandidates, WidgetKind $kind): array
    {
        return collect($contexts)
            ->map(fn (WidgetContext $context) => collect($gatherWidgetCandidates->execute($context))->firstWhere('kind', $kind)->widget)
            ->all();
    }
}
