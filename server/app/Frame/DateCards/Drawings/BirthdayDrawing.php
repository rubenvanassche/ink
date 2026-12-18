<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* Three balloons tied together, and a present. */
class BirthdayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $end = [164, 178];

        $this->balloon($canvas, 158, 98, 16, 20, 'pink', $end);
        $this->balloon($canvas, 176, 110, 11, 15, 'white', $end);
        $this->balloon($canvas, 170, 60, 19, 23, 'yellow', $end);

        $canvas
            ->rect(108, 162, 30, 18, 'yellow')
            ->rect(120, 162, 6, 18, 'red')
            ->rect(108, 169, 30, 4, 'red');
    }

    /** @param array{0: float, 1: float} $end where the string ends */
    protected function balloon(PixelCanvas $canvas, float $cx, float $cy, float $rx, float $ry, string $paint, array $end): void
    {
        $knot = $cy + $ry;

        $canvas
            ->polyline([[$cx, $knot], [$cx + 3, $knot + ($end[1] - $knot) * 0.4], $end], 'white', 2)
            ->ellipse($cx, $cy, $rx, $ry, $paint)
            ->polygon([[$cx, $knot - 2], [$cx + 4, $knot + 5], [$cx - 4, $knot + 5]], $paint)
            ->ellipse($cx - $rx * 0.4, $cy - $ry * 0.4, 2, 4, $paint === 'white' ? 'pink' : 'white');
    }
}
