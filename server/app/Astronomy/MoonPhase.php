<?php

namespace App\Astronomy;

/*
 * The four main phases fall on one day each; the days between them are waxing or waning.
 */
enum MoonPhase: string
{
    case NewMoon = 'new-moon';
    case Waxing = 'waxing';
    case FirstQuarter = 'first-quarter';
    case FullMoon = 'full-moon';
    case Waning = 'waning';
    case LastQuarter = 'last-quarter';

    public function label(): string
    {
        return match ($this) {
            self::NewMoon => 'Nieuwe maan',
            self::Waxing => 'Wassende maan',
            self::FirstQuarter => 'Eerste kwartier',
            self::FullMoon => 'Volle maan',
            self::Waning => 'Afnemende maan',
            self::LastQuarter => 'Laatste kwartier',
        };
    }

    public function isMain(): bool
    {
        return ! in_array($this, [self::Waxing, self::Waning], true);
    }
}
