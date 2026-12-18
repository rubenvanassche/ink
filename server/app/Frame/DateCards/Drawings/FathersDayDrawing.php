<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A striped tie under a white shirt collar. */
class FathersDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $this->tie($canvas);
    }

    public function days(): array
    {
        return range(8, 14);
    }

    public function months(): array
    {
        return ['juni'];
    }

    protected function tie(PixelCanvas $canvas): void
    {
        $blade = [[162, 74], [174, 74], [186, 150], [168, 170], [150, 150]];

        $canvas
            ->polygon([[140, 44], [165, 58], [151, 74]], 'white')
            ->polygon([[188, 44], [171, 58], [184, 74]], 'white')
            ->polygon([[158, 60], [178, 60], [174, 74], [162, 74]], 'red')
            ->clipped(
                fn (PixelCanvas $layer) => $layer->polygon($blade, 'red'),
                function (PixelCanvas $layer) {
                    for ($y = 70; $y < 200; $y += 18) {
                        $layer->line(140, $y + 16, 200, $y - 8, 'white', 4);
                    }
                },
            );
    }
}
