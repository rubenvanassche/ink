<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Data\Enums\WidgetLayout;
use App\Frame\Data\SunData;
use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetProvider;

/*
 * Zon: sunrise and sunset of today with the sun on its arc. A filler that is always there, 25.
 */
class SunWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): ?WidgetCandidateData
    {
        $times = $context->sunTimes();

        if ($times->rise === null || $times->set === null) {
            return null;
        }

        return new WidgetCandidateData(WidgetKind::Sun, 25, new WidgetData(
            icon: 'sunrise',
            title: 'Zon',
            layout: WidgetLayout::Sun,
            sun: new SunData($times->rise->format('H:i'), $times->set->format('H:i'), $context->moment->format('H:i')),
        ));
    }
}
