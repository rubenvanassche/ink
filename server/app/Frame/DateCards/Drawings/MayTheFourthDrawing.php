<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * One lightsaber: a white hilt with black grip rings, a red button and a wide grey emitter, and
 * a blade that glows light blue around a white core.
 */
class MayTheFourthDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        [$x, $y] = [100, 168];
        [$tipX, $tipY] = [176, 52];

        $length = hypot($tipX - $x, $tipY - $y);
        [$ux, $uy] = [($tipX - $x) / $length, ($tipY - $y) / $length];
        $at = fn (float $t, float $side = 0) => [$x + $ux * $t - $uy * $side, $y + $uy * $t + $ux * $side];

        $band = fn (float $from, float $to, float $width, string $paint) => $canvas->polygon([
            $at($from, -$width / 2), $at($to, -$width / 2), $at($to, $width / 2), $at($from, $width / 2),
        ], $paint);

        $canvas
            ->line(...[...$at(60), ...$at($length), 'sky', 18])
            ->line(...[...$at(60), ...$at($length - 4), 'white', 6]);

        $band(0, 8, 16, 'light_grey');
        $band(8, 50, 13, 'white');
        $band(50, 60, 18, 'light_grey');
        $band(58, 60, 18, 'black');

        foreach ([14, 22, 30] as $t) {
            $band($t, $t + 3, 13, 'black');
        }

        $band(38, 45, 4, 'red');
    }

    public function days(): array
    {
        return [4];
    }

    public function months(): array
    {
        return ['mei'];
    }
}
