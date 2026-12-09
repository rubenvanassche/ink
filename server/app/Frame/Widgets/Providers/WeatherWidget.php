<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Icons\WeatherCondition;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Weer: always there, in the first column. The temperature now, and the lowest and highest
 * temperature of today (the daily forecast, widened by the temperature now, because the KMI
 * minimum of a day is the minimum of the coming night). Without weather it shows dashes.
 */
class WeatherWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $current = $context->weather?->current;
        $today = $context->weather?->day($context->moment);

        $temperature = $current?->temperature;

        $condition = $current?->condition ?? $today?->condition;

        $icon = $condition === null || $temperature === null
            ? WeatherCondition::Cloudy
            : ($context->isDaytime() ? $condition : $condition->atNight());

        return new WidgetCandidateData(WidgetKind::Weather, 100, new WidgetData(
            icon: $icon->icon(),
            title: 'Weer',
            layout: WidgetLayout::Value,
            value: Text::degrees($temperature),
            sub: $this->range($temperature, $today?->minTemperature, $today?->maxTemperature),
        ));
    }

    protected function range(?float $now, ?float $min, ?float $max): ?string
    {
        if ($now === null) {
            return 'min. – · max. –';
        }

        if ($min === null || $max === null) {
            return null;
        }

        return 'min. '.Text::degrees(min($min, $now)).' · max. '.Text::degrees(max($max, $now));
    }
}
