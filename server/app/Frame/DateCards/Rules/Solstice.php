<?php

namespace App\Frame\DateCards\Rules;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;

/*
 * The local day of the June or the December solstice. The moment comes from Meeus,
 * Astronomical Algorithms, chapter 27 (mean solstice plus the 24 periodic terms), which is
 * within a minute for the years 2000 to 3000. In Belgium it falls on 20, 21 or 22 June and
 * 21 or 22 December.
 */
class Solstice implements Occasion
{
    /** @var array<string, string> */
    protected static array $days = [];

    public function __construct(protected bool $june) {}

    public function fallsOn(CarbonImmutable $day, ?DayWeatherData $weather): bool
    {
        if ($day->month !== ($this->june ? 6 : 12)) {
            return false;
        }

        $timezone = $day->timezone->getName();

        $key = "{$day->year}-{$this->june}-{$timezone}";

        self::$days[$key] ??= self::moment($day->year, $this->june)->setTimezone($timezone)->format('Y-m-d');

        return self::$days[$key] === $day->format('Y-m-d');
    }

    public function description(): string
    {
        return $this->june ? 'the day of the June solstice' : 'the day of the December solstice';
    }

    public static function moment(int $year, bool $june): CarbonImmutable
    {
        $y = ($year - 2000) / 1000;

        $mean = $june
            ? 2451716.56767 + 365241.62603 * $y + 0.00325 * $y ** 2 + 0.00888 * $y ** 3 - 0.00030 * $y ** 4
            : 2451900.05952 + 365242.74049 * $y - 0.06223 * $y ** 2 - 0.00823 * $y ** 3 + 0.00032 * $y ** 4;

        $t = ($mean - 2451545.0) / 36525;
        $w = deg2rad(35999.373 * $t - 2.47);
        $lambda = 1 + 0.0334 * cos($w) + 0.0007 * cos(2 * $w);

        $sum = 0;

        foreach (self::terms() as [$a, $b, $c]) {
            $sum += $a * cos(deg2rad($b + $c * $t));
        }

        $julianDay = $mean + 0.00001 * $sum / $lambda;

        // Terrestrial time runs about 69 seconds ahead of UTC in these years.
        $timestamp = ($julianDay - 2440587.5) * 86400 - 69;

        return CarbonImmutable::createFromTimestampUTC((int) round($timestamp));
    }

    /** @return array<int, array{0: int, 1: float, 2: float}> */
    protected static function terms(): array
    {
        return [
            [485, 324.96, 1934.136], [203, 337.23, 32964.467], [199, 342.08, 20.186], [182, 27.85, 445267.112],
            [156, 73.14, 45036.886], [136, 171.52, 22518.443], [77, 222.54, 65928.934], [74, 296.72, 3034.906],
            [70, 243.58, 9037.513], [58, 119.81, 33718.147], [52, 297.17, 150.678], [50, 21.02, 2281.226],
            [45, 247.54, 29929.562], [44, 325.15, 31555.956], [29, 60.93, 4443.417], [18, 155.12, 67555.328],
            [17, 288.79, 4562.452], [16, 198.04, 62894.029], [14, 199.76, 31436.921], [12, 95.39, 14577.848],
            [12, 287.11, 31931.756], [12, 320.81, 34777.259], [9, 227.73, 1222.114], [8, 15.45, 16859.074],
        ];
    }
}
