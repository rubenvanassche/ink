<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* Fireworks: one big burst and two small ones. */
class NewYearDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $this->burst($canvas, 154, 76, 30, 12, ['yellow', 'white']);
        $this->burst($canvas, 170, 142, 16, 8, ['pink']);
        $this->burst($canvas, 112, 171, 7, 8, ['yellow']);
    }

    public function days(): array
    {
        return [31, 1, 2];
    }

    public function months(): array
    {
        return ['december', 'januari'];
    }

    /** @param array<int, string> $paints */
    protected function burst(PixelCanvas $canvas, float $cx, float $cy, float $r, int $rays, array $paints): void
    {
        for ($ray = 0; $ray < $rays; $ray++) {
            $angle = deg2rad(-90 + $ray * 360 / $rays);
            $paint = $paints[$ray % count($paints)];

            $canvas
                ->line($cx + $r * 0.3 * cos($angle), $cy + $r * 0.3 * sin($angle), $cx + $r * 0.8 * cos($angle), $cy + $r * 0.8 * sin($angle), $paint, $r > 20 ? 3 : 2)
                ->circle($cx + $r * cos($angle), $cy + $r * sin($angle), $r > 20 ? 3 : 2, $paint);
        }
    }
}
