<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* Two interlocked golden rings side by side, one with a stone, and two hearts. */
class WeddingDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->ring(158, 90, 17, 5, 'yellow')
            ->ring(172, 106, 17, 5, 'yellow')
            ->ring(158, 90, 20, 11, 'black', 25, 70)
            ->ring(158, 90, 17, 5, 'yellow', 25, 70)
            ->polygon([[158, 60], [165, 67], [158, 75], [151, 67]], 'white');

        $this->heart($canvas, 118, 168, 20, 'pink');
        $this->heart($canvas, 146, 170, 14, 'white');
    }
}
