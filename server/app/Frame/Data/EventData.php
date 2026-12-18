<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\CalendarColor;
use Spatie\LaravelData\Data;

class EventData extends Data
{
    /* `more` marks the "+2" line that counts the events a full day cannot show. */
    public function __construct(
        public string $title,
        public ?CalendarColor $color,
        public bool $holiday,
        public bool $more = false,
    ) {}
}
