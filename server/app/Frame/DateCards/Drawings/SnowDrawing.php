<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* One big snowflake over a snow bank. */
class SnowDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $points = [[0, 196]];

        for ($x = 0; $x <= 196; $x += 4) {
            $points[] = [$x, 178 - 3 * sin($x / 16)];
        }

        $canvas->polygon([...$points, [196, 196]], 'white');

        $this->snowflake($canvas, 165, 90, 26, 'white', 4);
        $this->snowflake($canvas, 152, 146, 9, 'white', 2);
        $this->snowflake($canvas, 178, 46, 8, 'white', 2);
        $this->snowflake($canvas, 104, 170, 7, 'white', 2);
    }

    public function bleeds(): array
    {
        return ['right', 'bottom', 'left'];
    }

    public function months(): array
    {
        return ['november', 'december', 'januari', 'februari', 'maart'];
    }
}
