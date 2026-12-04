<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A boekentas with two buckles and a pencil under it. */
class FirstSchoolDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->ring(140, 62, 16, 4, 'white', 180, 360)
            ->rect(100, 60, 80, 64, 'orange')
            ->rect(100, 60, 80, 32, 'red')
            ->ellipse(140, 92, 40, 8, 'red')
            ->rect(116, 86, 10, 22, 'yellow')
            ->rect(154, 86, 10, 22, 'yellow')
            ->rect(119, 94, 4, 6, 'black')
            ->rect(157, 94, 4, 6, 'black');

        $canvas
            ->rect(40, 168, 120, 12, 'yellow')
            ->rect(40, 168, 120, 3, 'orange')
            ->rect(26, 168, 14, 12, 'pink')
            ->rect(38, 168, 4, 12, 'white')
            ->polygon([[160, 168], [182, 174], [160, 180]], 'light_orange')
            ->polygon([[176, 172], [182, 174], [176, 176]], 'black');
    }

    public function days(): array
    {
        return range(1, 7);
    }

    public function months(): array
    {
        return ['september'];
    }
}
