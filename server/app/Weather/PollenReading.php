<?php

namespace App\Weather;

use App\Frame\Data\Enums\PollenLevel;
use App\Weather\Enums\Plant;
use Spatie\LaravelData\Data;

/* The pollen level of one plant today. No level means the plant has no pollen worth naming. */
class PollenReading extends Data
{
    public function __construct(
        public Plant $plant,
        public ?PollenLevel $level,
    ) {}
}
