<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* An old fashioned thermometer filled to the top, under a corner of the sun. */
class HotDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas->circle(198, -2, 22, 'yellow');

        $this->rays($canvas, 198, -2, 27, 33, 8, 4, 'yellow', 5);

        $canvas
            ->circle(168, 52, 9, 'white')
            ->rect(159, 52, 18, 100, 'white')
            ->circle(168, 158, 16, 'white')
            ->circle(168, 158, 11, 'red')
            ->rect(164, 56, 8, 100, 'red');

        for ($y = 64; $y <= 124; $y += 12) {
            $canvas->rect($y % 24 === 16 ? 146 : 150, $y, $y % 24 === 16 ? 10 : 6, 2, 'white');
        }
    }

    public function bleeds(): array
    {
        return ['top', 'right'];
    }

    public function months(): array
    {
        return ['mei', 'juni', 'juli', 'augustus', 'september'];
    }
}
