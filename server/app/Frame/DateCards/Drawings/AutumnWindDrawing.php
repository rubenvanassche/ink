<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* Three leaves blown along two gusts of wind. */
class AutumnWindDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->polyline([[142, 92], [172, 92], [178, 90]], 'white', 3)
            ->ring(178, 82, 8, 3, 'white', 270, 90)
            ->polyline([[20, 178], [100, 178], [116, 176]], 'white', 3)
            ->ring(116, 168, 8, 3, 'white', 270, 90);

        $this->leaf($canvas, 166, 58, 21, -35, 'yellow');
        $this->leaf($canvas, 170, 130, 19, 25, 'light_orange');
        $this->leaf($canvas, 160, 170, 13, -20, 'orange');
    }

    public function months(): array
    {
        return ['september', 'oktober', 'november'];
    }

    /* A pointed leaf `$length` from the middle to the tip, turned `$tilt` degrees, with a stalk and a midrib. */
    protected function leaf(PixelCanvas $canvas, float $cx, float $cy, float $length, float $tilt, string $paint): void
    {
        $angle = deg2rad($tilt);
        $at = fn (float $x, float $y) => [$cx + $x * cos($angle) - $y * sin($angle), $cy + $x * sin($angle) + $y * cos($angle)];

        $points = [];

        for ($step = 0; $step <= 32; $step++) {
            $t = M_PI * $step / 16;
            $points[] = $at($length * cos($t), $length * 0.55 * sin($t) * (1 - 0.3 * cos($t)));
        }

        $canvas
            ->line(...[...$at(-$length, 0), ...$at(-$length - 8, 0), $paint, 3])
            ->polygon($points, $paint)
            ->line(...[...$at(-$length + 3, 0), ...$at($length - 5, 0), 'black', 2]);
    }
}
