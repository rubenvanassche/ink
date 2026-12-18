<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A paper fish with a strip of tape: the aprilvis. */
class AprilFoolsDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polygon([[66, 72], [92, 96], [66, 120]], 'sky')
            ->ellipse(132, 96, 46, 26, 'sky')
            ->polygon([[118, 72], [140, 60], [146, 72]], 'sky')
            ->circle(158, 90, 6, 'white')
            ->circle(160, 90, 3, 'black')
            ->ring(146, 96, 14, 3, 'white', 300, 60)
            ->line(172, 104, 160, 104, 'white', 2);

        $canvas->polygon([[104, 66], [130, 60], [134, 72], [108, 78]], 'yellow');

        foreach ([[112, 140], [132, 154], [96, 160]] as [$x, $y]) {
            $canvas->ring($x, $y, 5, 2, 'white');
        }
    }

    public function days(): array
    {
        return [1];
    }

    public function months(): array
    {
        return ['april'];
    }
}
