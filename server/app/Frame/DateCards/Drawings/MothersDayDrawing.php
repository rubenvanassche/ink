<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A bouquet of three flowers tied with a bow. */
class MothersDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        foreach ([[166, 60], [146, 102], [176, 110]] as [$x, $y]) {
            $canvas->line($x, $y, 166, 170, 'green', 4);
        }

        $canvas
            ->ellipse(140, 136, 10, 5, 'light_green')
            ->ellipse(178, 140, 9, 5, 'light_green');

        $this->flower($canvas, 166, 60, 16, 'pink', 'yellow');
        $this->flower($canvas, 146, 104, 13, 'yellow', 'red');
        $this->flower($canvas, 176, 110, 12, 'white', 'pink');

        $canvas
            ->polygon([[166, 160], [150, 152], [150, 168]], 'red')
            ->polygon([[166, 160], [182, 152], [182, 168]], 'red')
            ->circle(166, 160, 4, 'red')
            ->line(164, 162, 157, 176, 'red', 3)
            ->line(168, 162, 175, 176, 'red', 3);
    }

    public function days(): array
    {
        return range(8, 15);
    }

    public function months(): array
    {
        return ['mei', 'augustus'];
    }

    /* Five round petals around a heart. */
    protected function flower(PixelCanvas $canvas, float $cx, float $cy, float $r, string $petals, string $heart): void
    {
        for ($i = 0; $i < 5; $i++) {
            $angle = deg2rad(-90 + $i * 72);

            $canvas->circle($cx + $r * 0.55 * cos($angle), $cy + $r * 0.55 * sin($angle), $r * 0.5, $petals);
        }

        $canvas->circle($cx, $cy, $r * 0.32, $heart);
    }
}
