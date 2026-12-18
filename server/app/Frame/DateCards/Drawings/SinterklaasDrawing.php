<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * The mitre of Sinterklaas: tall and pointed, red, with a wide gold border, a gold band at the
 * bottom with stones, a gold vertical band and a gold cross on the front. A few pepernoten
 * lie below. Lappets hanging at the back read as legs at this size, so they are left out.
 */
class SinterklaasDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polygon($this->outline(0), 'yellow')
            ->polygon($this->outline(4), 'red')
            ->rect(112, 104, 62, 16, 'yellow')
            ->rect(112, 118, 62, 2, 'orange')
            ->rect(139, 52, 8, 52, 'yellow')
            ->rect(129, 64, 28, 7, 'yellow');

        foreach ([[121, 'red'], [134, 'white'], [152, 'white'], [165, 'red']] as [$x, $paint]) {
            $canvas->rect($x - 2, 110, 5, 5, $paint);
        }

        foreach ([[40, 174], [66, 168], [92, 176], [118, 170]] as [$x, $y]) {
            $canvas->circle($x, $y, 6, 'light_orange');
        }
    }

    public function days(): array
    {
        return [6];
    }

    public function months(): array
    {
        return ['december'];
    }

    /** @return array<int, array{0: float, 1: float}> the mitre, `$inset` pixels inside its outer edge */
    protected function outline(float $inset): array
    {
        return [
            [112 + $inset, 120],
            [110 + $inset, 82],
            [116 + $inset * 0.8, 62 + $inset * 0.4],
            [143, 38 + $inset * 1.5],
            [170 - $inset * 0.8, 62 + $inset * 0.4],
            [176 - $inset, 82],
            [174 - $inset, 120],
        ];
    }
}
