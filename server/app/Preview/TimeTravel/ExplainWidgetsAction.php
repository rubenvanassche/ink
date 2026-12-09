<?php

namespace App\Preview\TimeTravel;

use App\Frame\Actions\GatherWidgetCandidatesAction;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\FrameData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use Illuminate\Support\Collection;

/*
 * Every widget of the catalogue for one frame, with why it is in the band or not: pinned, won
 * on score, lost on score (with how many points it missed), or the reason its provider gives
 * for having nothing, asked again with the inputs the frame kept.
 */
class ExplainWidgetsAction
{
    public function __construct(protected GatherWidgetCandidatesAction $gatherWidgetCandidates) {}

    /** @return array<int, WidgetVerdict> shown first in column order, then the near misses, then the rest */
    public function execute(FrameData $frame, bool $replayed): array
    {
        if ($frame->candidates === []) {
            return [];
        }

        $candidates = collect($frame->candidates)->keyBy(fn (WidgetCandidateData $candidate) => $candidate->kind->value);

        $outcomes = $this->gatherWidgetCandidates->outcomes(new WidgetContext(
            $frame->updatedAt->setTimezone(config('frame.schedule.timezone')),
            $frame->weatherReport,
            null,
            $frame->groceryList,
            $frame->garbageSchedule,
        ));

        $contenders = $candidates->filter(fn (WidgetCandidateData $candidate) => $candidate->shown && ! $candidate->kind->isPinned())->values();

        return collect(WidgetKind::cases())
            ->map(fn (WidgetKind $kind) => $candidates->has($kind->value)
                ? $this->candidateVerdict($candidates[$kind->value], $contenders, $candidates)
                : $this->absentVerdict($kind, $outcomes[$kind->value] ?? null, $replayed))
            ->sort(fn (WidgetVerdict $a, WidgetVerdict $b) => [$a->outcome->isShown() ? 0 : 1, $a->outcome->isShown() ? $a->kind->column() : 0, $a->shortBy ?? PHP_INT_MAX, $a->outcome->order(), $a->kind->column()]
                <=> [$b->outcome->isShown() ? 0 : 1, $b->outcome->isShown() ? $b->kind->column() : 0, $b->shortBy ?? PHP_INT_MAX, $b->outcome->order(), $b->kind->column()])
            ->values()
            ->all();
    }

    /*
     * The lowest total that got a column: the line a candidate had to reach.
     */
    public function cut(FrameData $frame): ?int
    {
        return collect($frame->candidates)
            ->filter(fn (WidgetCandidateData $candidate) => $candidate->shown && ! $candidate->kind->isPinned())
            ->min(fn (WidgetCandidateData $candidate) => $candidate->total());
    }

    /**
     * @param  Collection<int, WidgetCandidateData>  $contenders  the shown candidates that are not pinned, highest total first
     * @param  Collection<string, WidgetCandidateData>  $candidates
     */
    protected function candidateVerdict(WidgetCandidateData $candidate, Collection $contenders, Collection $candidates): WidgetVerdict
    {
        if ($candidate->kind->isPinned()) {
            return new WidgetVerdict($candidate->kind, WidgetOutcome::Pinned, $candidate->kind === WidgetKind::Weather
                ? 'Always takes the first column.'
                : 'Takes the last column while the battery is low.', $candidate->widget, $candidate);
        }

        if ($candidate->shown) {
            return new WidgetVerdict($candidate->kind, WidgetOutcome::Won, $this->wonReason($candidate, $contenders, $candidates), $candidate->widget, $candidate);
        }

        $weakest = $contenders->last();

        if ($weakest === null) {
            return new WidgetVerdict($candidate->kind, WidgetOutcome::ScoreTooLow, 'The pinned widgets took every column.', $candidate->widget, $candidate, 0);
        }

        return new WidgetVerdict(
            $candidate->kind,
            WidgetOutcome::ScoreTooLow,
            $this->lostReason($candidate, $weakest, $contenders),
            $candidate->widget,
            $candidate,
            $weakest->total() - $candidate->total(),
        );
    }

    /**
     * @param  Collection<int, WidgetCandidateData>  $contenders
     * @param  Collection<string, WidgetCandidateData>  $candidates
     */
    protected function wonReason(WidgetCandidateData $candidate, Collection $contenders, Collection $candidates): string
    {
        $place = $contenders->search(fn (WidgetCandidateData $contender) => $contender->kind === $candidate->kind) + 1;

        $reason = $candidate->bonus > 0
            ? "Scored {$candidate->score}, plus {$candidate->bonus} because the previous frame showed it: {$candidate->total()}. Place {$place} of {$contenders->count()}."
            : "Scored {$candidate->score}. Place {$place} of {$contenders->count()}.";

        if ($candidate->bonus === 0) {
            return $reason;
        }

        $beaten = $candidates
            ->reject(fn (WidgetCandidateData $other) => $other->shown)
            ->filter(fn (WidgetCandidateData $other) => $other->total() > $candidate->score)
            ->first();

        return $beaten === null
            ? $reason
            : "{$reason} Without the bonus {$beaten->widget->title} ({$beaten->total()}) would have taken its place.";
    }

    /** @param Collection<int, WidgetCandidateData> $contenders */
    protected function lostReason(WidgetCandidateData $candidate, WidgetCandidateData $weakest, Collection $contenders): string
    {
        $total = $candidate->total();
        $own = $candidate->bonus > 0 ? ", even with its {$candidate->bonus} point bonus for being on the previous frame" : '';

        if ($total === $weakest->total()) {
            return $weakest->bonus > $candidate->bonus
                ? "Tied with {$weakest->widget->title} at {$total}{$own}. {$weakest->widget->title} was on the previous frame, so it stays."
                : "Tied with {$weakest->widget->title} at {$total}{$own}. {$weakest->widget->title} comes first in the column order, so it wins the tie.";
        }

        $keeper = $contenders
            ->filter(fn (WidgetCandidateData $contender) => $contender->bonus > 0 && $total > $contender->score)
            ->last();

        if ($keeper !== null) {
            return "Scored {$total}{$own}, more than {$keeper->widget->title} ({$keeper->score}). But {$keeper->widget->title} was on the previous frame and keeps its place with the stability bonus: {$keeper->score} + {$keeper->bonus} = {$keeper->total()}.";
        }

        $points = $weakest->total() - $total;

        return "{$points} ".($points === 1 ? 'point' : 'points')." short of {$weakest->widget->title} ({$weakest->total()}), the lowest widget in the band{$own}.";
    }

    protected function absentVerdict(WidgetKind $kind, WidgetCandidateData|NoWidget|null $outcome, bool $replayed): WidgetVerdict
    {
        [$outcome, $reason] = match (true) {
            ! $outcome instanceof NoWidget => [WidgetOutcome::NoData, 'Its provider had nothing for this moment.'],
            $outcome->outcome !== WidgetOutcome::SourceMissing => [$outcome->outcome, $outcome->reason],
            $kind === WidgetKind::Battery && $replayed => [WidgetOutcome::NothingToReport, 'The battery was not low. It shows below '.config('frame.battery.widget_below_mv').' mV.'],
            $replayed => [WidgetOutcome::SourceMissing, "The device frame had no {$outcome->reason}: the source failed or its answer was too old."],
            default => [WidgetOutcome::SourceMissing, "Built frames have no {$outcome->reason}: only a device frame asks for it."],
        };

        return new WidgetVerdict($kind, $outcome, $reason, new WidgetData(icon: $kind->icon(), title: $kind->title(), layout: WidgetLayout::Text));
    }
}
