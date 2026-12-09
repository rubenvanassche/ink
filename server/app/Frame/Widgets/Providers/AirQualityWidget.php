<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Lucht: the European Air Quality Index from `widgets.air_quality.from_index` (61, poor and
 * worse). Relevant: 50 at the bound, one more per two index points, at most 79. Home Assistant
 * has no air quality today, so this never appears from real data yet.
 */
class AirQualityWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $index = $context->weather?->airQualityIndex;
        $bound = (int) config('frame.widgets.air_quality.from_index');

        if ($index === null || $index < $bound) {
            return null;
        }

        return new WidgetCandidateData(WidgetKind::AirQuality, min(79, 50 + intdiv($index - $bound, 2)), new WidgetData(
            icon: 'air',
            title: 'Lucht',
            layout: WidgetLayout::Text,
            value: match (true) {
                $index <= 20 => 'Goed',
                $index <= 40 => 'Redelijk',
                $index <= 60 => 'Matig',
                $index <= 80 => 'Slecht',
                $index <= 100 => 'Zeer slecht',
                default => 'Extreem slecht',
            },
            airQualityIndex: $index,
        ));
    }
}
