<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class DayData extends Data
{
    /**
     * @param  array<int, BarSegmentData>  $bars
     * @param  array<int, EventData>  $events
     */
    public function __construct(
        public string $label,
        public bool $past,
        public bool $today,
        public bool $weekend,
        public ?string $birthday,
        public bool $broom,
        public array $bars,
        public array $events,
    ) {}
}
