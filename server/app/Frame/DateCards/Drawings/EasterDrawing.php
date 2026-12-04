<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* Painted eggs spread loosely. */
class EasterDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $this->egg($canvas, 167, 70, 17, 23, 14, 'yellow', 'red');
        $this->egg($canvas, 158, 128, 15, 19, -18, 'pink', 'white');
        $this->egg($canvas, 175, 164, 11, 14, 22, 'white', 'blue');
        $this->egg($canvas, 112, 164, 12, 15, -10, 'sky', 'white');
    }

    public function months(): array
    {
        return ['maart', 'april'];
    }

    /* An egg with a zigzag band in `$pattern`, clipped to the egg. */
    protected function egg(PixelCanvas $canvas, float $cx, float $cy, float $rx, float $ry, float $tilt, string $paint, string $pattern): void
    {
        $shape = fn (PixelCanvas $layer) => $layer->polygon($this->eggPoints($cx, $cy, $rx, $ry, $tilt), $paint);

        $canvas->clipped($shape, function (PixelCanvas $layer) use ($cx, $cy, $rx, $ry, $tilt, $pattern) {
            $shift = tan(deg2rad($tilt)) * $rx;

            $this->zigzag($layer, $cx - $rx - 4, $cx + $rx + 4, $cy, max(3, $ry / 6), $pattern, 3);

            foreach ([-0.5, 0.5] as $share) {
                $layer->circle($cx + $share * $rx - $shift * 0.5, $cy - $ry * 0.5, max(2, $ry / 9), $pattern);
            }
        });
    }
}
