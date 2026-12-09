<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Garbage\GarbageCollection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/*
 * Afval: the waste types of the next collection day, from `garbage.days_before` days before it
 * (1: the day before), so the family sees what goes out the evening before. Never on the
 * collection day itself: then the next collection day counts. Urgent: 80 the day before, 90
 * from `garbage.evening_from_hour` (18:00), when the bins go out. Earlier days of `days_before`
 * score 60. Types of `garbage.ignore` never show. Several types on one day show together,
 * joined with a comma.
 */
class GarbageWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $days = collect($context->garbage?->collections ?? [])
            ->reject(fn (GarbageCollection $collection) => $collection->isIgnored())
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

        return null;
    }

    /*
     * Days are counted on dates, not on hours, so a day of 23 or 25 hours (the clock change)
     * counts as one day.
     */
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

    /** @param Collection<int, GarbageCollection> $collections */
    protected function names(Collection $collections): string
    {
        return $collections
            ->map(fn (GarbageCollection $collection) => $collection->name())
            ->unique(fn (string $name) => mb_strtolower($name))
            ->implode(', ');
    }
}
