<?php

namespace App\Frame\Actions;

use App\Frame\Data\WidgetCandidateData;
use App\Frame\Widgets\WidgetKind;

/*
 * The four widgets of the band (docs/ARCHITECTURE.md section 10):
 *
 * - Weer always takes the first column, Batterij the last one when it applies;
 * - the other columns go to the highest scores, where a widget that the previous frame showed
 *   gets 5 extra points, so two widgets with nearly the same score do not swap every hour;
 * - among equal totals the widget that was shown wins, then the one earlier in the column
 *   order;
 * - the columns follow the fixed order of WidgetKind, not the score.
 */
class ChooseBandAction
{
    protected int $columns = 4;

    protected int $stabilityBonus = 5;

    /**
     * @param  array<int, WidgetCandidateData>  $candidates
     * @param  array<int, WidgetKind>  $previous  the widgets the previous frame showed
     * @return array<int, WidgetCandidateData> every candidate, ranked, with its bonus and whether it is shown
     */
    public function execute(array $candidates, array $previous = []): array
    {
        $ranked = collect($candidates)
            ->map(fn (WidgetCandidateData $candidate) => new WidgetCandidateData(
                $candidate->kind,
                $candidate->score,
                $candidate->widget,
                bonus: ! $candidate->kind->isPinned() && in_array($candidate->kind, $previous, true) ? $this->stabilityBonus : 0,
            ))
            ->sort(fn (WidgetCandidateData $a, WidgetCandidateData $b) => [$b->kind->isPinned(), $b->total(), $b->bonus, $a->kind->column()]
                <=> [$a->kind->isPinned(), $a->total(), $a->bonus, $b->kind->column()])
            ->values();

        $ranked->take($this->columns)->each(fn (WidgetCandidateData $candidate) => $candidate->shown = true);

        return $ranked->all();
    }

    /**
     * The shown widgets in their columns.
     *
     * @param  array<int, WidgetCandidateData>  $ranked
     * @return array<int, WidgetCandidateData>
     */
    public static function columns(array $ranked): array
    {
        return collect($ranked)
            ->filter(fn (WidgetCandidateData $candidate) => $candidate->shown)
            ->sortBy(fn (WidgetCandidateData $candidate) => $candidate->kind->column())
            ->values()
            ->all();
    }
}
