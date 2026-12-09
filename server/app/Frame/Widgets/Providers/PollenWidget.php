<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\PollenReading;

/*
 * Pollen: the plants of `weather.pollen` at the highest level today, from
 * `widgets.pollen.from_level` (hoog). Relevant: laag 40, matig 45, hoog 55, zeer hoog 65.
 */
class PollenWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $levels = PollenLevel::cases();
        $bound = array_search(PollenLevel::from(config('frame.widgets.pollen.from_level')), $levels, true);

        $readings = collect($context->weather?->pollen ?? [])
            ->filter(fn (PollenReading $reading) => $reading->level !== null && array_search($reading->level, $levels, true) >= $bound);

        if ($readings->isEmpty()) {
            return null;
        }

        $highest = $readings->max(fn (PollenReading $reading) => array_search($reading->level, $levels, true));
        $level = $levels[$highest];

        $plants = $readings
            ->filter(fn (PollenReading $reading) => $reading->level === $level)
            ->map(fn (PollenReading $reading) => $reading->plant->value)
            ->implode(', ');

        return new WidgetCandidateData(WidgetKind::Pollen, match ($level) {
            PollenLevel::Low => 40,
            PollenLevel::Moderate => 45,
            PollenLevel::High => 55,
            PollenLevel::VeryHigh => 65,
        }, new WidgetData(
            icon: 'pollen',
            title: 'Pollen',
            layout: WidgetLayout::Text,
            value: ucfirst($plants).": {$level->value}",
            pollenLevel: $level,
        ));
    }
}
