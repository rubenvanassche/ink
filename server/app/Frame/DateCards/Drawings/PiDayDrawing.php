<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A big pi and a circle with its diameter. */
class PiDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polygon([[122, 64], [128, 52], [186, 52], [186, 64]], 'yellow')
            ->polygon([[138, 64], [148, 64], [146, 104], [140, 120], [130, 122], [128, 116], [136, 104]], 'yellow')
            ->polygon([[162, 64], [172, 64], [172, 108], [177, 113], [183, 110], [185, 116], [178, 123], [166, 121], [162, 110]], 'yellow');

        $canvas
            ->ring(152, 160, 18, 4, 'white')
            ->line(136, 160, 168, 160, 'white', 3)
            ->circle(152, 160, 3, 'yellow');
    }

    public function days(): array
    {
        return [14];
    }

    public function months(): array
    {
        return ['maart'];
    }
}
