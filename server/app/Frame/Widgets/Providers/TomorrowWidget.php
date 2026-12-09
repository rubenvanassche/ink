<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Icons\WeatherCondition;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\Beaufort;
use App\Weather\DayForecast;

/*
 * Morgen: from 17:00, tomorrow's maximum and weather. 60 when tomorrow brings the weather of a
 * weather date card or wind from the bound of Wind, else 45.
 */
class TomorrowWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        if ($context->moment->hour < 17) {
            return new NoWidget(WidgetOutcome::OutsideItsTime, 'Shows from 17:00.');
        }

        if ($context->weather === null) {
            return NoWidget::missing('weather');
        }

        $tomorrow = $context->weather->day($context->moment->addDay());

        if ($tomorrow?->maxTemperature === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no forecast for tomorrow.');
        }

        return new WidgetCandidateData(WidgetKind::Tomorrow, $this->isNotable($tomorrow) ? 60 : 45, new WidgetData(
            icon: ($tomorrow->condition ?? WeatherCondition::Cloudy)->icon(),
            title: 'Morgen',
            layout: WidgetLayout::Value,
            value: Text::degrees($tomorrow->maxTemperature),
            sub: $this->description($tomorrow),
        ));
    }

    protected function description(DayForecast $day): string
    {
        if (in_array($day->condition, [WeatherCondition::Snow, WeatherCondition::Sleet], true)) {
            return $day->condition->label();
        }

        if (($day->precipitation ?? 0) >= 0.5) {
            $label = in_array($day->condition, [WeatherCondition::Thunderstorm, WeatherCondition::Showers], true) ? $day->condition->label() : 'regen';

            return (int) round($day->precipitation)." mm {$label}";
        }

        if ($day->condition !== WeatherCondition::Sunny) {
            return 'droog';
        }

        return $day->maxTemperature > config('frame.date_cards.weather.hot_above_degrees') ? 'zonnig en heet' : 'droog en zonnig';
    }

    protected function isNotable(DayForecast $day): bool
    {
        $thresholds = config('frame.date_cards.weather');

        return ($day->precipitation ?? 0) >= $thresholds['light_rain_mm']
            || $day->maxTemperature > $thresholds['hot_above_degrees']
            || $day->maxTemperature < $thresholds['frost_below_degrees']
            || in_array($day->condition, [WeatherCondition::Snow, WeatherCondition::Sleet], true)
            || Beaufort::fromKilometresPerHour($day->windSpeed ?? 0) >= config('frame.widgets.wind.from_beaufort');
    }
}
