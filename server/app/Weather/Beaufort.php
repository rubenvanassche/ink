<?php

namespace App\Weather;

/*
 * The Beaufort scale from a wind speed in km/h, with the usual upper bounds of each force.
 */
class Beaufort
{
    public static function fromKilometresPerHour(float $speed): int
    {
        $upperBounds = [1, 5, 11, 19, 28, 38, 49, 61, 74, 88, 102, 117];

        foreach ($upperBounds as $force => $bound) {
            if ($speed <= $bound) {
                return $force;
            }
        }

        return 12;
    }
}
