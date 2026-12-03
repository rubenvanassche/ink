<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class RainBarData extends Data
{
    public function __construct(
        public int $height,
        public bool $high,
    ) {}
}
