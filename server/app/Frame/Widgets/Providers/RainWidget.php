<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\RainBarData;
use App\Frame\Data\RainData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\RainStep;

/*
 * Regen: rain of at least 0.1 mm per hour on the radar in the next two hours, with 12 bars of
 * 10 minutes. Urgent, from 80 for a drizzle to 89, so a warning (95 and up) stays above it.
 */
class RainWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        if ($context->weather === null) {
            return NoWidget::missing('weather');
        }

        $rain = $context->weather->rain;
        $from = $context->moment;
        $until = $from->addHours(2);

        if ($rain === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no rain radar.');
        }

        if (! $rain->covers($from, $until)) {
            return new NoWidget(WidgetOutcome::NoData, 'The rain radar did not cover the next 2 hours.');
        }

        $steps = collect($rain->between($from, $until));
        $wet = $steps->filter(fn (RainStep $step) => $step->intensity >= 0.1)->values();

        if ($wet->isEmpty()) {
            $peak = $steps->max(fn (RainStep $step) => $step->intensity) ?? 0;

            return $peak <= 0
                ? new NoWidget(WidgetOutcome::NothingToReport, 'Dry on the radar for the next 2 hours.')
                : new NoWidget(WidgetOutcome::BelowThreshold, 'At most '.rtrim(rtrim(number_format($peak, 2, '.', ''), '0'), '.').' mm per hour in the next 2 hours. It shows from 0.1 mm.');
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
        return collect(range(0, 11))
            ->map(function (int $bar) use ($context) {
                $from = $context->moment->addMinutes($bar * 10);

                $intensity = collect($context->weather->rain->between($from, $from->addMinutes(10)))->max(fn (RainStep $step) => $step->intensity) ?? 0;

                return new RainBarData($this->height($intensity), $intensity >= 2);
            })
            ->all();
    }

    /*
     * A dry step keeps the lowest bar of 5 pixels, as the design draws it. Rain grows on a log
     * scale up to 32 pixels at 10 mm per hour, so a drizzle shows and a downpour does not dwarf
     * a normal shower.
     */
    protected function height(float $intensity): int
    {
        if ($intensity <= 0) {
            return 5;
        }

        return (int) round(5 + 27 * min(1, log(1 + $intensity) / log(11)));
    }
}
