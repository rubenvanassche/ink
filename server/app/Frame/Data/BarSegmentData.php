<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\BarPosition;
use App\Frame\Data\Enums\CalendarColor;
use Spatie\LaravelData\Data;

class BarSegmentData extends Data
{
    /*
     * Without a colour the segment is an empty track, so a bar in the second track stays on its
     * line. The segment with the label says over how many days of its week row the label may run
     * (`labelDays`), and whether the bar ends within them, where the label stops a little earlier.
     */
    public function __construct(
        public ?CalendarColor $color,
        public BarPosition $position,
        public ?string $label,
        public int $labelDays = 1,
        public bool $labelReachesEnd = false,
    ) {}
}
