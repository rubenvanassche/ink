<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * Three levels of rain on the black card: the same four drops in a loose zigzag down the right
 * column, and the level shows in their size. Light rain has small white drops, rain bigger
 * white drops, heavy rain the biggest drops in blue with a white edge and a white shine.
 */
class RainDrawing extends DateCardDrawing
{
    public function __construct(protected int $level) {}

    public function draw(PixelCanvas $canvas): void
    {
        $height = match ($this->level) {
            1 => 14,
            2 => 24,
            3 => 36,
        };

        foreach ([[158, 56], [176, 90], [162, 124], [176, 160]] as [$x, $middle]) {
            $this->rainDrop($canvas, $x, $middle, $height);
        }
    }

    /* A drop `$height` pixels high, centred on `$x, $middle`. */
    protected function rainDrop(PixelCanvas $canvas, float $x, float $middle, float $height): void
    {
        $r = $height * 0.36;
        $cy = $middle + $height / 2 - $r;

        if ($this->level < 3) {
            $this->drop($canvas, $x, $cy, $r, $height - $r, 'white');

            return;
        }

        $this->drop($canvas, $x, $cy, $r, $height - $r, 'white');
        $this->drop($canvas, $x, $cy, $r - 2.5, $height - $r - 3, 'blue');

        $canvas->ellipse($x - $r * 0.4, $cy - 1, 1.5, 3, 'white');
    }
}
