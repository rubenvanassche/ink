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
use App\Weather\Enums\WarningLevel;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;

/* Waarschuwing: the most severe KMI warning of now and the next 24 hours, the earliest among equals. */
class WarningWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        $moment = $context->moment;

        if ($context->weather === null) {
            return NoWidget::missing('weather');
        }

        if ($context->weather->warnings === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The weather had no warnings of the KMI.');
        }

        $warning = collect($context->weather->warnings)
            ->filter(fn (WeatherWarning $warning) => $warning->holdsBetween($moment, $moment->addDay()))
            ->sortBy([
                fn (WeatherWarning $a, WeatherWarning $b) => $b->level->value <=> $a->level->value,
                fn (WeatherWarning $a, WeatherWarning $b) => $a->from->getTimestamp() <=> $b->from->getTimestamp(),
            ])
            ->first();

        if ($warning === null) {
            return $this->nothing($context);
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
        $type = $warning->type;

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

    protected function nothing(WidgetContext $context): NoWidget
    {
        $later = collect($context->weather->warnings)
            ->filter(fn (WeatherWarning $warning) => $warning->from->greaterThan($context->moment->addDay()))
            ->sortBy(fn (WeatherWarning $warning) => $warning->from->getTimestamp())
            ->first();

        return new NoWidget(WidgetOutcome::NothingToReport, $later === null
            ? 'No KMI warning now or in the next 24 hours.'
            : "No KMI warning in the next 24 hours. The next one starts {$later->from->setTimezone($context->moment->timezone)->format('D j M H:i')}.");
    }
}
