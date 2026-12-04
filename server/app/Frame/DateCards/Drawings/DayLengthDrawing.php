<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * The longest day starts the summer: a sunflower. The shortest day starts the winter: a
 * candle that shines in the long night.
 */
class DayLengthDrawing extends DateCardDrawing
{
    public function __construct(protected bool $longest) {}

    public function draw(PixelCanvas $canvas): void
    {
        $this->longest ? $this->sunflower($canvas) : $this->candle($canvas);
    }

    public function days(): array
    {
        return [20, 21, 22];
    }

    public function months(): array
    {
        return [$this->longest ? 'juni' : 'december'];
    }

    protected function sunflower(PixelCanvas $canvas): void
    {
        $canvas
            ->polyline([[165, 96], [162, 140], [158, 180]], 'green', 5)
            ->polygon($this->eggPoints(146, 144, 6, 14, -60), 'light_green')
            ->polygon($this->eggPoints(175, 152, 6, 12, 60), 'light_green');

        for ($petal = 0; $petal < 12; $petal++) {
            $angle = $petal * 30;
            $radians = deg2rad($angle - 90);

            $canvas->polygon($this->eggPoints(165 + 16 * cos($radians), 74 + 16 * sin($radians), 5, 9, $angle + 180), 'yellow');
        }

        $canvas->circle(165, 74, 11, 'brown');

        foreach ([[-5, -4], [4, -5], [-5, 4], [5, 4], [0, 0]] as [$dx, $dy]) {
            $canvas->rect(164 + $dx, 73 + $dy, 2, 2, 'black');
        }
    }

    protected function candle(PixelCanvas $canvas): void
    {
        $this->rays($canvas, 166, 68, 15, 22, 10, 3, 'yellow', -90 + 18);

        $canvas
            ->rect(154, 96, 24, 70, 'red')
            ->rect(157, 96, 5, 66, 'pink')
            ->line(166, 96, 166, 88, 'white', 2)
            ->ellipse(166, 168, 24, 6, 'yellow');

        $this->drop($canvas, 166, 76, 9, 22, 'yellow');
        $this->drop($canvas, 166, 80, 4, 10, 'white');

        $canvas
            ->polygon($this->eggPoints(140, 166, 5, 12, -70), 'green')
            ->polygon($this->eggPoints(148, 170, 5, 11, -40), 'green')
            ->circle(152, 164, 3, 'red')
            ->circle(158, 170, 3, 'red');

        foreach ([[148, 46], [182, 42], [182, 128], [150, 136]] as [$x, $y]) {
            $this->star($canvas, $x, $y, 5, 'white', 0.4);
        }
    }
}
