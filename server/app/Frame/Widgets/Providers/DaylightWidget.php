<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;
use Carbon\CarbonImmutable;

class DaylightWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        $today = $context->sunTimes()->dayLength();
        $yesterday = $context->sunTimes($context->moment->subDay())->dayLength();

        if ($today === null || $yesterday === null) {
            return new NoWidget(WidgetOutcome::NoData, 'The sun does not rise or set on this day.');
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

    /*
     * The local days of the solstices in Belgium are 20 or 21 June and 21 or 22 December, true
     * for 2026 to 2048.
     */
    protected function daysFromSolstice(WidgetContext $context): int
    {
        $day = $context->moment->startOfDay();

        return collect([$day->year - 1, $day->year, $day->year + 1])
            ->flatMap(fn (int $year) => [
                $day->setDate($year, 6, CarbonImmutable::create($year)->isLeapYear() ? 20 : 21),
                $day->setDate($year, 12, CarbonImmutable::create($year + 1)->isLeapYear() ? 22 : 21),
            ])
            ->map(fn (CarbonImmutable $solstice) => (int) abs($day->diffInDays($solstice)))
            ->min();
    }
}
