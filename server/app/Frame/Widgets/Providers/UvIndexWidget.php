<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\HourForecast;

/*
 * Zonkracht: the highest UV index of the rest of today (now and the hours until midnight), from
 * `widgets.uv_index.from_index` (6). A morning frame already warns for noon. Relevant: 50 at
 * the bound, 5 more per step above it, at most 79.
 */
class UvIndexWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $weather = $context->weather;

        if ($weather === null) {
            return null;
        }

        $highest = collect($weather->hoursBetween($context->moment, $context->moment->addDay()->startOfDay()))
            ->map(fn (HourForecast $hour) => $hour->uvIndex)
            ->push($weather->current?->uvIndex)
            ->filter(fn (?float $index) => $index !== null)
            ->max();

        if ($highest === null) {
            return null;
        }

        $index = (int) round($highest);
        $bound = (int) config('frame.widgets.uv_index.from_index');

        if ($index < $bound) {
            return null;
        }

        return new WidgetCandidateData(WidgetKind::UvIndex, min(79, 50 + 5 * ($index - $bound)), new WidgetData(
            icon: 'sunglasses',
            title: 'Zonkracht',
            layout: WidgetLayout::Value,
            uvIndex: $index,
        ));
    }
}
