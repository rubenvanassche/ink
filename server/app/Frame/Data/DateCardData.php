<?php

namespace App\Frame\Data;

use App\Frame\Data\Enums\DateCardVariant;
use Spatie\LaravelData\Data;

class DateCardData extends Data
{
    public function __construct(
        public string $weekday,
        public string $day,
        public string $month,
        public DateCardVariant $variant,
        public ?string $decoration,
    ) {}
}
