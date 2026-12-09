<?php

namespace App\Weather;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/* The rain intensity of one step, in mm per hour. */
class RainStep extends Data
{
    public function __construct(
        public CarbonImmutable $time,
        public float $intensity,
    ) {}
}
