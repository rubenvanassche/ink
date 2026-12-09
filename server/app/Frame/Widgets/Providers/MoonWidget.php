<?php

namespace App\Frame\Widgets\Providers;

use App\Astronomy\Moon;
use App\Astronomy\MoonPhase;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Icons\WeatherCondition;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\HourForecast;

/*
 * Maan: the phase of today. A filler: 35 on the day of full and new moon, 20 on the day of a
 * quarter, 10 otherwise. On the day of full moon the sub line says "heldere nacht" when the
 * forecast for the evening (21:00 to midnight) is clear.
 */
class MoonWidget implements WidgetProvider
{
    public function __construct(protected Moon $moon) {}

    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $phase = $this->moon->phaseOn($context->moment);

        return new WidgetCandidateData(WidgetKind::Moon, match ($phase) {
            MoonPhase::FullMoon, MoonPhase::NewMoon => 35,
            MoonPhase::FirstQuarter, MoonPhase::LastQuarter => 20,
            default => 10,
        }, new WidgetData(
            icon: 'moon',
            title: 'Maan',
            layout: WidgetLayout::Text,
            value: $phase->label(),
            sub: match ($phase) {
                MoonPhase::FirstQuarter => 'wassende maan',
                MoonPhase::LastQuarter => 'afnemende maan',
                MoonPhase::FullMoon => $this->isClearEvening($context) ? 'heldere nacht' : null,
                default => null,
            },
        ));
    }

    protected function isClearEvening(WidgetContext $context): bool
    {
        $evening = $context->moment->setTime(21, 0);

        $hours = $context->weather?->hoursBetween($evening, $evening->addHours(3)) ?? [];

        if ($hours === []) {
            return false;
        }

        return collect($hours)->every(fn (HourForecast $hour) => in_array($hour->condition, [WeatherCondition::Sunny, WeatherCondition::ClearNight], true));
    }
}
