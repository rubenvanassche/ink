<?php

namespace App\Frame\DateCards\Rules;

use Carbon\CarbonImmutable;

class MonthList
{
    /** @param array<int, int> $months */
    public static function describe(array $months): string
    {
        $first = CarbonImmutable::create(2000, $months[0], 1)->format('F');
        $last = CarbonImmutable::create(2000, $months[count($months) - 1], 1)->format('F');

        return "{$first} to {$last}";
    }
}
