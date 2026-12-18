<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* The head of a black cat with yellow eyes, cut out from the black card by a white edge. */
class FridayThe13thDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polygon([[128, 84], [132, 44], [152, 70]], 'black')
            ->polygon([[184, 84], [180, 44], [160, 70]], 'black')
            ->ellipse(156, 95, 30, 27, 'black')
            ->outline('white', ['black'], 2)
            ->polygon([[134, 72], [136, 56], [146, 68]], 'pink')
            ->polygon([[178, 72], [176, 56], [166, 68]], 'pink')
            ->ellipse(144, 92, 8, 7, 'yellow')
            ->ellipse(168, 92, 8, 7, 'yellow')
            ->rect(143, 86, 2, 12, 'black')
            ->rect(167, 86, 2, 12, 'black')
            ->polygon([[151, 104], [161, 104], [156, 110]], 'pink');

        foreach ([[-1, 0], [1, 0]] as [$side]) {
            $canvas
                ->line(156 + $side * 16, 108, 156 + $side * 28, 104, 'white', 2)
                ->line(156 + $side * 16, 112, 156 + $side * 28, 114, 'white', 2);
        }
    }

    public function days(): array
    {
        return [13];
    }
}
