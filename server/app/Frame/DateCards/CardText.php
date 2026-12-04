<?php

namespace App\Frame\DateCards;

/*
 * Where the text of a decorated card lands, in canvas pixels, measured from the snapped render
 * of every weekday, day number and month in the corner layout (weekday 17 px, number 112 px,
 * month 24 px). A drawing keeps at least `margin()` pixels away from these boxes.
 */
class CardText
{
    public static function margin(): int
    {
        return 6;
    }

    /** @return array<string, int> the rightmost pixel of each weekday */
    public static function weekdays(): array
    {
        return ['maandag' => 132, 'dinsdag' => 121, 'woensdag' => 150, 'donderdag' => 164, 'vrijdag' => 113, 'zaterdag' => 140, 'zondag' => 111];
    }

    /** @return array<int, int> the rightmost pixel of each day number */
    public static function numbers(): array
    {
        return [
            1 => 46, 2 => 66, 3 => 63, 4 => 66, 5 => 62, 6 => 67, 7 => 61, 8 => 64, 9 => 67, 10 => 113,
            11 => 88, 12 => 108, 13 => 105, 14 => 108, 15 => 104, 16 => 109, 17 => 103, 18 => 106, 19 => 109, 20 => 133,
            21 => 108, 22 => 128, 23 => 125, 24 => 128, 25 => 124, 26 => 129, 27 => 123, 28 => 126, 29 => 129, 30 => 129,
            31 => 104,
        ];
    }

    /** @return array<string, int> the rightmost pixel of each month */
    public static function months(): array
    {
        return [
            'januari' => 93, 'februari' => 104, 'maart' => 84, 'april' => 63, 'mei' => 54, 'juni' => 53,
            'juli' => 45, 'augustus' => 120, 'september' => 142, 'oktober' => 105, 'november' => 134, 'december' => 133,
        ];
    }

    /**
     * The boxes of the widest text a drawing can meet on its days and months, as
     * [left, top, right, bottom] with inclusive edges.
     *
     * @param  array<int, int>  $days
     * @param  array<int, string>  $months
     * @return array<int, array{0: int, 1: int, 2: int, 3: int}>
     */
    public static function boxes(array $days, array $months): array
    {
        return [
            [0, 16, max(self::weekdays()), 30],
            [0, 37, max(array_map(fn (int $day) => self::numbers()[$day], $days)), 118],
            [0, 131, max(array_map(fn (string $month) => self::months()[$month], $months)), 153],
        ];
    }
}
