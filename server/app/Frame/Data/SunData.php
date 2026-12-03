<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class SunData extends Data
{
    public function __construct(
        public float $x,
        public float $y,
    ) {}
}
