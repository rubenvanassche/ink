<?php

namespace App\Calendar;

use App\Frame\Data\DayData;
use App\Frame\Data\LegendItemData;
use Carbon\CarbonImmutable;

/*
 * The six weeks of the frame, from the Monday `from` up to (not including) `until`, both local
 * midnights, with the legend of the footer.
 */
class CalendarWeeks
{
    /**
     * @param  array<int, DayData>  $days
     * @param  array<int, LegendItemData>  $legend
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $until,
        public array $days,
        public array $legend,
    ) {}
}
