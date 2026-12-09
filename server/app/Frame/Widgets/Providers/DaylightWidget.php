<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\DateCards\Rules\Solstice;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Daglicht: the time from sunrise to sunset and the difference with yesterday. A filler: 15,
 * rising to 35 on the shortest and the longest day (2 more for every day closer, from ten days
 * before).
 */
class DaylightWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $today = $context->sunTimes()->dayLength();
        $yesterday = $context->sunTimes($context->moment->subDay())->dayLength();

        if ($today === null || $yesterday === null) {
            return null;
        }

        $minutes = intdiv($today + 30, 60);
        $difference = (int) round(($today - $yesterday) / 60);

        return new WidgetCandidateData(WidgetKind::Daylight, 15 + 2 * max(0, 10 - $this->daysFromSolstice($context)), new WidgetData(
            icon: 'daylight',
            title: 'Daglicht',
            layout: WidgetLayout::Text,
            value: intdiv($minutes, 60).' u '.sprintf('%02d', $minutes % 60),
            sub: match (true) {
                $difference > 0 => "{$difference} min langer dan gisteren",
                $difference < 0 => abs($difference).' min korter dan gisteren',
                default => 'even lang als gisteren',
            },
        ));
    }

    protected function daysFromSolstice(WidgetContext $context): int
    {
        $day = $context->moment->startOfDay();

        return collect([$day->year - 1, $day->year, $day->year + 1])
            ->flatMap(fn (int $year) => [Solstice::moment($year, june: true), Solstice::moment($year, june: false)])
            ->map(fn ($solstice) => abs($day->diffInDays($solstice->setTimezone($day->timezone)->startOfDay())))
            ->min();
    }
}
