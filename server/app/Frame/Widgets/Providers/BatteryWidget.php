<?php

namespace App\Frame\Widgets\Providers;

use App\Device\Battery;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Batterij: pinned to the last column while the battery is low (App\Device\Battery, the same
 * rule as the battery notification), with a rough percentage.
 */
class BatteryWidget implements WidgetProvider
{
    public function __construct(protected Battery $battery) {}

    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $voltage = $context->batteryMv;

        if ($voltage === null || ! $this->battery->isLow($voltage)) {
            return null;
        }

        return new WidgetCandidateData(WidgetKind::Battery, 100, new WidgetData(
            icon: 'battery',
            title: 'Batterij',
            layout: WidgetLayout::Value,
            value: $this->battery->percent($voltage).'%',
        ));
    }
}
