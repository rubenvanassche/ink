<?php

namespace App\Frame\Data;

use Spatie\LaravelData\Data;

class DateCardData extends Data
{
    /* `decoration` names a drawing (App\Frame\DateCards\Decoration); without one the card is an ordinary day. */
    public function __construct(
        public string $weekday,
        public string $day,
        public string $month,
        public ?string $decoration,
    ) {}
}
