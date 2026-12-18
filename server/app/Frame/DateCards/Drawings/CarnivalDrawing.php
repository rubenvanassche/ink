<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A carnival mask on a stick with three feathers, and a little confetti. */
class CarnivalDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polygon($this->eggPoints(154, 102, 6, 26, -20), 'pink')
            ->polygon($this->eggPoints(167, 96, 6, 28, 0), 'white')
            ->polygon($this->eggPoints(179, 104, 6, 24, 18), 'sky')
            ->line(122, 150, 108, 176, 'white', 4)
            ->ellipse(136, 146, 20, 17, 'yellow')
            ->ellipse(168, 146, 20, 17, 'yellow')
            ->rect(136, 132, 32, 16, 'yellow')
            ->ellipse(136, 145, 8, 6, 'black')
            ->ellipse(168, 145, 8, 6, 'black')
            ->polygon([[152, 151], [158, 159], [146, 159]], 'red');

        foreach ([[152, 50, 'yellow'], [128, 174, 'pink'], [66, 175, 'sky'], [182, 172, 'white']] as [$x, $y, $paint]) {
            $canvas->polygon([[$x, $y - 5], [$x + 5, $y], [$x, $y + 5], [$x - 5, $y]], $paint);
        }
    }

    public function months(): array
    {
        return ['februari', 'maart'];
    }
}
