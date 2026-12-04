<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A golden crown with jewels and the star the kings followed. */
class EpiphanyDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polygon([[94, 122], [94, 100], [100, 62], [118, 90], [140, 52], [162, 90], [180, 62], [186, 100], [186, 122]], 'yellow')
            ->rect(94, 100, 92, 4, 'orange')
            ->circle(100, 60, 5, 'white')
            ->circle(140, 50, 5, 'white')
            ->circle(180, 60, 5, 'white')
            ->ellipse(116, 112, 6, 5, 'red')
            ->polygon([[140, 105], [147, 112], [140, 119], [133, 112]], 'blue')
            ->ellipse(164, 112, 6, 5, 'red');

        $this->star($canvas, 176, 168, 11, 'yellow', 0.4);
        $this->star($canvas, 140, 176, 5, 'white', 0.4);
    }

    public function days(): array
    {
        return [6];
    }

    public function months(): array
    {
        return ['januari'];
    }
}
