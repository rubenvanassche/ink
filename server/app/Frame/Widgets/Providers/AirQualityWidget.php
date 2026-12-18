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

class AirQualityWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        if ($context->weather === null) {
            return NoWidget::missing('weather');
        }

        $index = $context->weather->airQualityIndex;
        $bound = (int) config('frame.widgets.air_quality.from_index');

        if ($index === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no air quality index.');
        }

        if ($index < $bound) {
            return new NoWidget(WidgetOutcome::BelowThreshold, "Air quality index {$index}. It shows from {$bound}.");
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
