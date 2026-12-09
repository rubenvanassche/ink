<?php

namespace App\Weather;

use App\Frame\Data\Enums\PollenLevel;
use Spatie\LaravelData\Data;

/* The pollen level of one plant (its Dutch name) today. No level means no pollen worth naming. */
class PollenReading extends Data
{
    public function __construct(
        public string $plant,
        public ?PollenLevel $level,
    ) {}
}
