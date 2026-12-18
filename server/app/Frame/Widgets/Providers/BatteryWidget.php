<?php

namespace App\Frame\Widgets\Providers;

use App\Device\Battery;
use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;

class BatteryWidget implements WidgetProvider
{
    public function __construct(protected Battery $battery) {}

    public function candidate(WidgetContext $context): WidgetCandidateData|NoWidget
    {
        $voltage = $context->batteryMv;

        if ($voltage === null) {
            return NoWidget::missing('battery voltage');
        }

        if (! $this->battery->isLow($voltage)) {
            return new NoWidget(WidgetOutcome::NothingToReport, 'The battery was not low. It shows below '.config('frame.battery.widget_below_mv').' mV.');
        }

        return new WidgetCandidateData(WidgetKind::Battery, 100, new WidgetData(
            icon: 'battery',
            title: 'Batterij',
            layout: WidgetLayout::Value,
            value: $this->battery->percent($voltage).'%',
        ));
    }
}
