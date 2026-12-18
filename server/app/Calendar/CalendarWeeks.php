<?php

namespace App\Calendar;

use App\Frame\Data\DayData;
use App\Frame\Data\LegendItemData;

/* The 42 days of the six weeks of the frame, with the legend of the footer. */
class CalendarWeeks
{
    /**
     * @param  array<int, DayData>  $days
     * @param  array<int, LegendItemData>  $legend
     */
    public function __construct(
        public array $days,
        public array $legend,
    ) {}
}
