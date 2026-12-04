<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A big jack-o'-lantern with a small pumpkin above it. */
class HalloweenDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $this->pumpkin($canvas, 166, 76, 20, 15, face: false);
        $this->pumpkin($canvas, 160, 158, 44, 36);
    }

    public function bleeds(): array
    {
        return ['right', 'bottom'];
    }

    public function days(): array
    {
        return range(25, 31);
    }

    public function months(): array
    {
        return ['oktober'];
    }

    protected function pumpkin(PixelCanvas $canvas, float $cx, float $cy, float $rx, float $ry, bool $face = true): void
    {
        $side = $rx * 0.58;
        $middle = $rx * 0.46;

        $canvas
            ->line($cx - 2, $cy - $ry + 2, $cx + $rx * 0.12, $cy - $ry - $ry * 0.4, 'green', max(4, round($rx / 8)))
            ->ellipse($cx - $rx + $side, $cy + 1, $side, $ry - 1, 'orange')
            ->ellipse($cx + $rx - $side, $cy + 1, $side, $ry - 1, 'orange')
            ->ellipse($cx, $cy, $middle + 2, $ry - 3, 'black')
            ->ellipse($cx, $cy, $middle, $ry, 'light_orange');

        if (! $face) {
            return;
        }

        $eye = $rx * 0.26;

        $canvas
            ->polygon([[$cx - $rx * 0.46, $cy - 2], [$cx - $rx * 0.1, $cy - 2], [$cx - $rx * 0.28, $cy - 2 - $eye]], 'black')
            ->polygon([[$cx + $rx * 0.1, $cy - 2], [$cx + $rx * 0.46, $cy - 2], [$cx + $rx * 0.28, $cy - 2 - $eye]], 'black')
            ->polygon([
                [$cx - $rx * 0.55, $cy + $ry * 0.2],
                [$cx - $rx * 0.3, $cy + $ry * 0.32],
                [$cx - $rx * 0.15, $cy + $ry * 0.22],
                [$cx, $cy + $ry * 0.34],
                [$cx + $rx * 0.15, $cy + $ry * 0.22],
                [$cx + $rx * 0.3, $cy + $ry * 0.32],
                [$cx + $rx * 0.55, $cy + $ry * 0.2],
                [$cx + $rx * 0.4, $cy + $ry * 0.58],
                [$cx, $cy + $ry * 0.68],
                [$cx - $rx * 0.4, $cy + $ry * 0.58],
            ], 'black');
    }
}
