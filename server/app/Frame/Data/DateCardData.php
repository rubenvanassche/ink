<?php

namespace App\Frame\Data;

use App\Frame\DateCards\Decoration;
use Carbon\CarbonImmutable;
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

    public static function forDay(CarbonImmutable $day, ?Decoration $decoration): self
    {
        $day = $day->locale('nl');

        return new self(
            weekday: ucfirst($day->dayName),
            day: (string) $day->day,
            month: $day->monthName,
            decoration: $decoration?->value,
        );
    }
}
