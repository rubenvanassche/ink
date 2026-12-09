<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\Beaufort;
use App\Weather\HourForecast;

/*
 * Wind: the strongest wind now or in the next six hours. A gust now only shows when the widget
 * shows the wind now: under a stronger wind forecast for later it would tell about another moment.
 */
class WindWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        $weather = $context->weather;

        if ($weather === null) {
            return NoWidget::missing('weather');
        }

        $readings = collect($weather->hoursBetween($context->moment, $context->moment->addHours(6)))
            ->map(fn (HourForecast $hour) => ['now' => false, 'speed' => $hour->windSpeed, 'gust' => $hour->windGust, 'bearing' => $hour->windBearing])
            ->prepend(['now' => true, 'speed' => $weather->current?->windSpeed, 'gust' => $weather->current?->windGust, 'bearing' => $weather->current?->windBearing])
            ->filter(fn (array $reading) => $reading['speed'] !== null);

        if ($readings->isEmpty()) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no wind speed.');
        }

        $strongest = $readings->sortByDesc('speed')->first();
        $force = Beaufort::fromKilometresPerHour($strongest['speed']);
        $bound = (int) config('frame.widgets.wind.from_beaufort');

        if ($force < $bound) {
            return new NoWidget(WidgetOutcome::BelowThreshold, "At most {$force} Bft now and in the next 6 hours. It shows from {$bound} Bft.");
        }

        $gust = $readings
            ->reject(fn (array $reading) => $reading['now'] && ! $strongest['now'])
            ->max('gust');

        return new WidgetCandidateData(WidgetKind::Wind, min(79, 50 + 6 * ($force - $bound)), new WidgetData(
            icon: 'wind',
            title: 'Wind',
            layout: WidgetLayout::Text,
            value: $strongest['bearing'] === null ? "{$force} Bft" : "{$force} Bft uit het ".Text::windFrom($strongest['bearing']),
            sub: $gust === null ? null : 'rukwinden '.(int) round($gust).' km/u',
        ));
    }
}
