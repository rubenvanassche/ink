<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\PollenReading;

/* Pollen: the plants of `weather.pollen` at the highest level of today, from hoog. */
class PollenWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        if ($context->weather === null) {
            return NoWidget::missing('weather');
        }

        if ($context->weather->pollen === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no pollen readings.');
        }

        $levels = PollenLevel::cases();

        $readings = collect($context->weather->pollen)->filter(fn (PollenReading $reading) => $reading->level !== null);

        if ($readings->isEmpty()) {
            return new NoWidget(WidgetOutcome::NothingToReport, 'No pollen of the watched plants in the air.');
        }

        $level = $levels[$readings->max(fn (PollenReading $reading) => array_search($reading->level, $levels, true))];
        $highest = $readings->filter(fn (PollenReading $reading) => $reading->level === $level);

        if (array_search($level, $levels, true) < array_search(PollenLevel::High, $levels, true)) {
            return new NoWidget(WidgetOutcome::BelowThreshold, ucfirst($highest->first()->plant)." at most {$level->value}. It shows from ".PollenLevel::High->value.'.');
        }

        return new WidgetCandidateData(WidgetKind::Pollen, $level === PollenLevel::VeryHigh ? 65 : 55, new WidgetData(
            icon: 'pollen',
            title: 'Pollen',
            layout: WidgetLayout::Text,
            value: ucfirst($highest->map(fn (PollenReading $reading) => $reading->plant)->implode(', ')).": {$level->value}",
            pollenLevel: $level,
        ));
    }
}
