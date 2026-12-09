<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Batterij: pinned to the last column below `battery.widget_below_mv`. A placeholder until
 * milestone 10: step 1 of docs/ARCHITECTURE.md section 14 is a prediction of the days left from
 * the voltage history, and the percentage here is a straight line from `battery.cutoff_mv`
 * (0%) to `battery.full_mv` (100%), which a lithium cell does not follow.
 */
class BatteryWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $voltage = $context->batteryMv;

        if ($voltage === null || $voltage >= config('frame.battery.widget_below_mv')) {
            return null;
        }

        $cutoff = config('frame.battery.cutoff_mv');
        $percent = (int) round(100 * ($voltage - $cutoff) / (config('frame.battery.full_mv') - $cutoff));

        return new WidgetCandidateData(WidgetKind::Battery, 100, new WidgetData(
            icon: 'battery',
            title: 'Batterij',
            layout: WidgetLayout::Value,
            value: max(0, min(100, $percent)).'%',
        ));
    }
}
