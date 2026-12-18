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
use App\Weather\HourForecast;

/* Zonkracht: the highest UV index of now and the rest of today, from `widgets.uv_index.from_index`. */
class UvIndexWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        $weather = $context->weather;

        if ($weather === null) {
            return NoWidget::missing('weather');
        }

        $highest = collect($weather->hoursBetween($context->moment, $context->moment->addDay()->startOfDay()))
            ->map(fn (HourForecast $hour) => $hour->uvIndex)
            ->push($weather->current?->uvIndex)
            ->filter(fn (?float $index) => $index !== null)
            ->max();

        if ($highest === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no UV index.');
        }

        $index = (int) round($highest);
        $bound = (int) config('frame.widgets.uv_index.from_index');

        if ($index < $bound) {
            return new NoWidget(WidgetOutcome::BelowThreshold, "UV index at most {$index} for the rest of today. It shows from {$bound}.");
        }

        return new WidgetCandidateData(WidgetKind::UvIndex, min(79, 50 + 5 * ($index - $bound)), new WidgetData(
            icon: 'sunglasses',
            title: 'Zonkracht',
            layout: WidgetLayout::Value,
            uvIndex: $index,
        ));
    }
}
