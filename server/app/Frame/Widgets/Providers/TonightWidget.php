<?php

namespace App\Frame\Widgets\Providers;

use App\Frame\Widgets\NoWidget;
use App\Frame\Widgets\WidgetContext;
use App\Frame\Widgets\WidgetOutcome;
use App\Frame\Widgets\WidgetProvider;

/* Vanavond: on the list of widgets, not connected to a source yet. */
class TonightWidget implements WidgetProvider
{
    public function candidate(WidgetContext $context): NoWidget
    {
        return new NoWidget(WidgetOutcome::NotConnected, 'Not connected to any source yet.');
    }
}
