<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\Text;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;
use App\Weather\Enums\WarningLevel;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;

/*
 * Waarschuwing: a KMI warning that holds now or within the next 24 hours, the most severe one
 * (the earliest among equals). Scored above everything else: code geel 95, oranje 98, rood 100.
 */
class WarningWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $moment = $context->moment;

        $warning = collect($context->weather?->warnings ?? [])
            ->filter(fn (WeatherWarning $warning) => $warning->holdsBetween($moment, $moment->addDay()))
            ->sortBy([
                fn (WeatherWarning $a, WeatherWarning $b) => $b->level->value <=> $a->level->value,
                fn (WeatherWarning $a, WeatherWarning $b) => $a->from->getTimestamp() <=> $b->from->getTimestamp(),
            ])
            ->first();

        if ($warning === null) {
            return null;
        }

        return new WidgetCandidateData(WidgetKind::Warning, match ($warning->level) {
            WarningLevel::Yellow => 95,
            WarningLevel::Orange => 98,
            WarningLevel::Red => 100,
        }, new WidgetData(
            icon: 'warning',
            title: 'Opgelet',
            layout: WidgetLayout::Text,
            value: $warning->level->label(),
            sub: $this->period($warning, $moment),
            accent: $warning->level->accent(),
        ));
    }

    protected function period(WeatherWarning $warning, CarbonImmutable $moment): string
    {
        $type = $warning->type->label();

        if ($warning->from->greaterThan($moment)) {
            return "{$type} {$this->when($warning->from, $moment)}vanaf ".Text::hour($warning->from);
        }

        if ($warning->until === null) {
            return $type;
        }

        return "{$type} tot {$this->when($warning->until, $moment)}".Text::hour($warning->until);
    }

    protected function when(CarbonImmutable $time, CarbonImmutable $moment): string
    {
        return $time->isSameDay($moment) ? '' : 'morgen ';
    }
}
