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
use App\Weather\Beaufort;
use App\Weather\DayForecast;

/*
 * Morgen: from `widgets.tomorrow.from_hour` (17:00), the highest temperature and the weather of
 * tomorrow. Relevant: 45, or 60 when tomorrow brings a weather date card's weather (rain from
 * the light rain amount, heat, frost or snow) or wind from the wind widget's bound.
 */
class TomorrowWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        if ($context->moment->hour < (int) config('frame.widgets.tomorrow.from_hour')) {
            return null;
        }

        $tomorrow = $context->weather?->day($context->moment->addDay());

        if ($tomorrow?->maxTemperature === null) {
            return null;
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
