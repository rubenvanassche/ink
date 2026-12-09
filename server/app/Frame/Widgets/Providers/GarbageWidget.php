<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;
use App\Garbage\GarbageCollection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/*
 * Afval: the next collection day from `garbage.days_before` days before it, never on the
 * collection day itself. Days are counted on dates, so the clock change needs nothing.
 */
class GarbageWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        if ($context->garbage === null) {
            return NoWidget::missing('garbage collections');
        }

        $today = $context->moment->format('Y-m-d');

        $days = collect($context->garbage->collections)
            ->reject(fn (GarbageCollection $collection) => $collection->isIgnored())
            ->filter(fn (GarbageCollection $collection) => $collection->date >= $today)
            ->groupBy(fn (GarbageCollection $collection) => $collection->date)
            ->sortKeys();

        foreach ($days as $date => $collections) {
            $score = $this->score($context->moment, $date);

            if ($score === null) {
                continue;
            }

            return new WidgetCandidateData(WidgetKind::Garbage, $score, new WidgetData(
                icon: 'trash',
                title: 'Afval',
                layout: WidgetLayout::Text,
                value: $this->names($collections),
            ));
        }

        return $this->reason($context, $days);
    }

    protected function score(CarbonImmutable $moment, string $date): ?int
    {
        $daysAhead = (int) CarbonImmutable::createFromFormat('!Y-m-d', $moment->format('Y-m-d'), 'UTC')
            ->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC'), absolute: false);

        if ($daysAhead < 1 || $daysAhead > config('frame.garbage.days_before')) {
            return null;
        }

        if ($daysAhead > 1) {
            return 60;
        }

        return $moment->hour >= config('frame.garbage.evening_from_hour') ? 90 : 80;
    }

    /** @param Collection<string, Collection<int, GarbageCollection>> $days */
    protected function reason(WidgetContext $context, Collection $days): NoWidget
    {
        if ($days->isEmpty()) {
            return new NoWidget(WidgetOutcome::NothingToReport, 'No collection in the schedule.');
        }

        $today = $context->moment->format('Y-m-d');
        $daysBefore = (int) config('frame.garbage.days_before');
        $next = $days->keys()->first(fn (string $date) => $date > $today);

        $upcoming = $next === null
            ? ''
            : ' Next: '.$this->names($days[$next]).' on '.CarbonImmutable::parse($next, $context->moment->timezone)->format('D j M').', it shows from '.($daysBefore === 1 ? 'the day before' : "{$daysBefore} days before").'.';

        if ($days->has($today)) {
            return new NoWidget(WidgetOutcome::OutsideItsTime, 'Collected today ('.$this->names($days[$today]).'): the bins are out, so it no longer shows.'.$upcoming);
        }

        return new NoWidget(WidgetOutcome::OutsideItsTime, ltrim($upcoming));
    }

    /** @param Collection<int, GarbageCollection> $collections */
    protected function names(Collection $collections): string
    {
        return $collections
            ->map(fn (GarbageCollection $collection) => $collection->name())
            ->unique(fn (string $name) => mb_strtolower($name))
            ->implode(', ');
    }
}
