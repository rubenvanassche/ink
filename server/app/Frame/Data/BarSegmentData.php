<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\BarPosition;
use App\Frame\Data\Enums\CalendarColor;
use Spatie\LaravelData\Data;

class BarSegmentData extends Data
{
    public function __construct(
        public CalendarColor $color,
        public BarPosition $position,
        public ?string $label,
    ) {}
}
