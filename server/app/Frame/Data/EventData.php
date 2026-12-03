<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\CalendarColor;
use Spatie\LaravelData\Data;

class EventData extends Data
{
    public function __construct(
        public string $title,
        public ?CalendarColor $color,
        public bool $holiday,
    ) {}
}
