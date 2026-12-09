<?php

namespace App\Preview\TimeTravel;

use App\Frame\Data\WidgetCandidateData;
use App\Frame\Data\WidgetData;
use App\Frame\Widgets\WidgetKind;
use App\Frame\Widgets\WidgetOutcome;

/*
 * One widget of one frame and why it is or is not in the band. A candidate carries the widget
 * as the frame would draw it; a widget that had nothing carries only its icon and title.
 */
class WidgetVerdict
{
    public function __construct(
        public WidgetKind $kind,
        public WidgetOutcome $outcome,
        public string $reason,
        public WidgetData $widget,
        public ?WidgetCandidateData $candidate = null,
        public ?int $shortBy = null,
    ) {}
}
