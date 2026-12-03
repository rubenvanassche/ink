<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\CalendarColor;
use Spatie\LaravelData\Data;

class LegendItemData extends Data
{
    public function __construct(
        public string $name,
        public CalendarColor $color,
    ) {}
}
