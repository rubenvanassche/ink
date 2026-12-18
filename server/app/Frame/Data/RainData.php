<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class RainData extends Data
{
    /** @param array<int, RainBarData> $bars */
    public function __construct(
        public array $bars,
        public string $from,
        public string $to,
    ) {}
}
