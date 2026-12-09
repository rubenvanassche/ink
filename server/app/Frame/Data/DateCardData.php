<?php

namespace App\Frame\Data;

use App\Frame\DateCards\CardText;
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
        return new self(
            weekday: ['Maandag', 'Dinsdag', 'Woensdag', 'Donderdag', 'Vrijdag', 'Zaterdag', 'Zondag'][$day->dayOfWeekIso - 1],
            day: (string) $day->day,
            month: array_keys(CardText::months())[$day->month - 1],
            decoration: $decoration?->value,
        );
    }
}
