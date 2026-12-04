<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A big clock with an arrow under it that turns it one hour. */
class ClockChangeDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->circle(163, 98, 26, 'white')
            ->ring(163, 98, 26, 3, 'yellow');

        for ($hour = 0; $hour < 12; $hour++) {
            $radians = deg2rad($hour * 30);
            $long = $hour % 3 === 0;

            $canvas->line(163 + ($long ? 15 : 18) * cos($radians), 98 + ($long ? 15 : 18) * sin($radians), 163 + 21 * cos($radians), 98 + 23 * sin($radians), 'black', $long ? 3 : 2);
        }

        $canvas
            ->line(163, 98, 163, 82, 'black', 4)
            ->line(163, 98, 180, 104, 'black', 3)
            ->circle(163, 98, 3, 'red');

        $end = deg2rad(125);
        [$ex, $ey] = [163 + 35.5 * cos($end), 98 + 35.5 * sin($end)];
        [$tx, $ty] = [-sin($end), cos($end)];

        $canvas
            ->ring(163, 98, 38, 5, 'yellow', 55, 125)
            ->polygon([
                [$ex + $tx * 8, $ey + $ty * 8],
                [$ex + cos($end) * 8, $ey + sin($end) * 8],
                [$ex - cos($end) * 8, $ey - sin($end) * 8],
            ], 'yellow');
    }

    public function days(): array
    {
        return range(25, 31);
    }

    public function months(): array
    {
        return ['maart', 'oktober'];
    }
}
