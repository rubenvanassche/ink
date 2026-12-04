<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * One tree that grows and gets decorated from 7 December: a small tree (1), a bigger one (2),
 * full size (3), the first baubles (4), all baubles (5), the star (6), kerstavond with lights
 * and presents (8), then snow (7, 25 to 30 December). The tree is light green (a yellow and
 * green mix) with solid green shadows under the tiers and white snow on the branches, because
 * the solid green ink alone hardly shows on black.
 */
class ChristmasDrawing extends DateCardDrawing
{
    public function __construct(protected int $step) {}

    public function draw(PixelCanvas $canvas): void
    {
        [$height, $width] = match ($this->step) {
            1 => [72, 32],
            2 => [102, 42],
            default => [132, 46],
        };

        $this->tree($canvas, 165, 181 - $height, $height, $width);

        if ($this->step >= 4) {
            $this->baubles($canvas, $this->step === 4 ? 3 : 8);
        }

        if ($this->step === 8) {
            $this->lights($canvas);
        }

        if ($this->step >= 6) {
            $this->star($canvas, 165, $this->step === 8 ? 51 : 49, $this->step === 8 ? 13 : 11, 'yellow', 0.42);
        }

        if ($this->step >= 7) {
            $this->presents($canvas);
        }

        if ($this->step === 7) {
            $this->snow($canvas);
        }
    }

    public function bleeds(): array
    {
        return $this->step === 7 ? ['right', 'bottom', 'left'] : [];
    }

    public function days(): array
    {
        return match ($this->step) {
            1 => [7, 8, 9],
            2 => [10, 11, 12],
            3 => [13, 14, 15],
            4 => [16, 17, 18],
            5 => [19, 20, 21],
            6 => [22, 23],
            7 => range(25, 30),
            8 => [24],
        };
    }

    public function months(): array
    {
        return ['december'];
    }

    protected function tree(PixelCanvas $canvas, float $cx, float $top, float $height, float $width): void
    {
        $canvas->rect(round($cx - $width * 0.09), round($top + $height * 0.9), round($width * 0.18), ceil($height * 0.1) - 1, 'brown');

        foreach ([[0, 0.42, 0.6], [0.24, 0.68, 0.82], [0.46, 0.92, 1.0]] as [$apex, $base, $share]) {
            $y = $top + $height * $base;
            $half = $width * $share / 2;
            $tier = [[$cx, $top + $height * $apex], [$cx + $half, $y], [$cx - $half, $y]];

            $canvas
                ->polygon($tier, 'light_green')
                ->polygon([[$cx - $half, $y], [$cx + $half, $y], [$cx + $half - 5, $y - 5], [$cx - $half + 5, $y - 5]], 'green')
                ->polygon([[$cx - $half - 1, $y + 1], [$cx - $half + 9, $y - 3], [$cx - $half + 5, $y + 2]], 'white')
                ->polygon([[$cx + $half + 1, $y + 1], [$cx + $half - 9, $y - 3], [$cx + $half - 5, $y + 2]], 'white');
        }
    }

    protected function baubles(PixelCanvas $canvas, int $count): void
    {
        $spots = [[158, 98, 'red'], [173, 128, 'white'], [154, 154, 'yellow'], [170, 82, 'yellow'], [150, 126, 'red'], [179, 158, 'red'], [165, 114, 'white'], [165, 166, 'white']];

        foreach (array_slice($spots, 0, $count) as [$x, $y, $paint]) {
            $canvas->circle($x, $y, 4, $paint);
        }
    }

    protected function lights(PixelCanvas $canvas): void
    {
        foreach ([[161, 70], [169, 74], [152, 106], [161, 110], [178, 106], [148, 146], [158, 148], [174, 144], [182, 148]] as [$x, $y]) {
            $canvas->rect($x - 1, $y - 1, 3, 3, 'yellow');
        }
    }

    protected function presents(PixelCanvas $canvas): void
    {
        $canvas
            ->rect(104, 162, 28, 18, 'red')
            ->rect(115, 162, 6, 18, 'yellow')
            ->rect(104, 169, 28, 4, 'yellow')
            ->rect(80, 168, 20, 12, 'white')
            ->rect(88, 168, 4, 12, 'red')
            ->rect(80, 172, 20, 4, 'red');
    }

    protected function snow(PixelCanvas $canvas): void
    {
        $points = [[0, 196]];

        for ($x = 0; $x <= 196; $x += 4) {
            $points[] = [$x, 182 - 2 * sin($x / 12)];
        }

        $canvas->polygon([...$points, [196, 196]], 'white');

        foreach ([[184, 38], [142, 168], [60, 166], [30, 172], [146, 60], [184, 128]] as [$x, $y]) {
            $canvas->rect($x - 1, $y - 3, 2, 6, 'white')->rect($x - 3, $y - 1, 6, 2, 'white');
        }
    }
}
