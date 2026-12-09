<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\RainBarData;
use App\Frame\Data\RainData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\RainStep;

/*
 * Regen: rain in the next two hours, from the radar. The value is the time the rain starts and
 * stops inside those two hours, the bars show the heaviest step of every `bar_minutes` (8 bars
 * of 15 minutes as designed, or 12 of 10 minutes). Urgent, from 80 for a drizzle to 89 for
 * 3 mm per hour or more, so a warning (95 and up) always stays above it, also with the
 * stability bonus. A radar that does not reach two hours ahead counts as no rain data.
 */
class RainWidget implements WidgetProvider
{
    protected int $windowMinutes = 120;

    protected int $lowestBar = 5;

    protected int $highestBar = 32;

    protected float $fullBarIntensity = 10;

    protected float $highBarIntensity = 2;

    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $rain = $context->weather?->rain;

        $from = $context->moment;
        $until = $from->addMinutes($this->windowMinutes);

        if ($rain === null || ! $rain->covers($from, $until)) {
            return null;
        }

        $minimum = (float) config('frame.widgets.rain.minimum_mm_per_hour');

        $wet = collect($rain->between($from, $until))
            ->filter(fn (RainStep $step) => $step->intensity >= $minimum)
            ->values();

        if ($wet->isEmpty()) {
            return null;
        }

        $start = $wet->first()->time->max($from);
        $end = $wet->last()->time->addMinutes($rain->stepMinutes)->min($until);
        $peak = $wet->max(fn (RainStep $step) => $step->intensity);

        return new WidgetCandidateData(WidgetKind::Rain, 80 + min(9, (int) round($peak * 3)), new WidgetData(
            icon: 'umbrella',
            title: 'Regen',
            layout: WidgetLayout::Rain,
            value: Text::period($start, $end),
            rain: new RainData($this->bars($context), Text::hour($from), Text::hour($until)),
        ));
    }

    /** @return array<int, RainBarData> */
    protected function bars(WidgetContext $context): array
    {
        $minutes = (int) config('frame.widgets.rain.bar_minutes');
        $rain = $context->weather->rain;

        return collect(range(0, intdiv($this->windowMinutes, $minutes) - 1))
            ->map(function (int $bar) use ($context, $minutes, $rain) {
                $from = $context->moment->addMinutes($bar * $minutes);

                $intensity = collect($rain->between($from, $from->addMinutes($minutes)))->max(fn (RainStep $step) => $step->intensity) ?? 0;

                return new RainBarData($this->height($intensity), $intensity >= $this->highBarIntensity);
            })
            ->all();
    }

    /*
     * A dry step keeps the lowest bar, as the design draws it. Rain grows on a log scale, so a
     * drizzle shows and a downpour does not dwarf a normal shower.
     */
    protected function height(float $intensity): int
    {
        if ($intensity <= 0) {
            return $this->lowestBar;
        }

        $share = min(1, log(1 + $intensity) / log(1 + $this->fullBarIntensity));

        return (int) round($this->lowestBar + ($this->highestBar - $this->lowestBar) * $share);
    }
}
