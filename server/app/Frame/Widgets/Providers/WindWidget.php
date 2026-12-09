<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\Beaufort;
use App\Weather\HourForecast;

/*
 * Wind: the strongest wind now or in the next six hours, from `widgets.wind.from_beaufort`
 * (5). Relevant: 50 at the bound, 6 more per Beaufort above it, at most 79. The sub line names
 * the strongest gust when the source has gusts (KMI and Met.no have none; the gust sensor of
 * `weather.gust_entity` gives the gust now). A gust now only shows when the widget shows the
 * wind now: under a stronger wind forecast for later it would tell about another moment.
 */
class WindWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $weather = $context->weather;

        if ($weather === null) {
            return null;
        }

        $readings = collect($weather->hoursBetween($context->moment, $context->moment->addHours(6)))
            ->map(fn (HourForecast $hour) => ['now' => false, 'speed' => $hour->windSpeed, 'gust' => $hour->windGust, 'bearing' => $hour->windBearing])
            ->prepend(['now' => true, 'speed' => $weather->current?->windSpeed, 'gust' => $weather->current?->windGust, 'bearing' => $weather->current?->windBearing])
            ->filter(fn (array $reading) => $reading['speed'] !== null);

        if ($readings->isEmpty()) {
            return null;
        }

        $strongest = $readings->sortByDesc('speed')->first();
        $force = Beaufort::fromKilometresPerHour($strongest['speed']);
        $bound = (int) config('frame.widgets.wind.from_beaufort');

        if ($force < $bound) {
            return null;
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
