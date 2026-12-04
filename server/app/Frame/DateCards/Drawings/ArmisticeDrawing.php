<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* One big poppy with a bud. */
class ArmisticeDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polyline([[152, 98], [156, 140], [162, 178]], 'green', 4)
            ->polyline([[158, 150], [176, 128], [180, 118]], 'green', 3)
            ->ellipse(180, 112, 7, 10, 'green')
            ->ellipse(180, 108, 5, 6, 'red');

        foreach ([[-15, -13], [15, -13], [-17, 11], [17, 11]] as [$dx, $dy]) {
            $canvas->circle(150 + $dx, 76 + $dy, 22, 'red');
        }

        foreach ([[-15, -13], [15, -13]] as [$dx, $dy]) {
            $canvas->ellipse(150 + $dx * 1.25, 76 + $dy * 1.6, 9, 5, 'orange');
        }

        $canvas->circle(150, 76, 9, 'black');

        foreach (range(0, 7) as $i) {
            $canvas->circle(150 + 13 * cos(deg2rad($i * 45)), 76 + 13 * sin(deg2rad($i * 45)), 2, 'black');
        }
    }

    public function days(): array
    {
        return [11];
    }

    public function months(): array
    {
        return ['november'];
    }
}
