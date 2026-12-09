<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/* Every day from `$from` to `$to` days after Easter Sunday (negative is before), both included. */
class EasterDays implements Occasion
{
    public function __construct(
        protected int $from,
        protected int $to,
        protected string $label,
    ) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        $date = CarbonImmutable::create($day->year, $day->month, $day->day, 0, 0, 0, 'UTC');

        $offset = (int) self::sunday($day->year)->diffInDays($date, absolute: false);

        return $offset >= $this->from && $offset <= $this->to;
    }

    public function description(): string
    {
        return $this->label;
    }

    /* Easter Sunday of the Western churches (the anonymous Gregorian algorithm), as a date in UTC. */
    public static function sunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = ($h + $l - 7 * $m + 114) % 31 + 1;

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, 'UTC');
    }
}
