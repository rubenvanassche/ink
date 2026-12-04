<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/*
 * Three levels of rain on the black card, with an optional small cloud at the top. Light rain
 * has a few small drops and much air, rain many larger drops (some blue with a white edge),
 * heavy rain dense slanted streaks with splashes at the bottom.
 */
class RainDrawing extends DateCardDrawing
{
    public function __construct(
        protected int $level,
        protected bool $cloud = false,
    ) {}

    public function draw(PixelCanvas $canvas): void
    {
        if ($this->cloud) {
            $canvas
                ->circle(158, 56, 9, 'white')
                ->circle(170, 49, 12, 'white')
                ->circle(181, 57, 8, 'white')
                ->rect(150, 56, 38, 9, 'white');
        }

        $shift = $this->cloud ? 18 : 0;

        match ($this->level) {
            1 => $this->drops($canvas, [[156, 66 + $shift, 'white'], [180, 104, 'white'], [158, 140, 'white'], [104, 172, 'white']], 4, 10),
            2 => $this->drops($canvas, [
                [150, 54 + $shift, 'white'], [176, 52 + $shift, 'blue'], [162, 84 + $shift, 'blue'], [182, 94, 'white'],
                [152, 116, 'white'], [174, 128, 'blue'], [160, 158, 'white'], [182, 166, 'white'],
                [30, 174, 'white'], [62, 174, 'white'], [94, 174, 'white'], [126, 174, 'white'],
            ], 6, 15),
            3 => $this->downpour($canvas, $shift),
        };
    }

    /** @param array<int, array{0: float, 1: float, 2: string}> $drops */
    protected function drops(PixelCanvas $canvas, array $drops, float $r, float $length): void
    {
        foreach ($drops as [$x, $y, $paint]) {
            $small = $y > 160;
            $size = $small ? min($r, 5) : $r;
            $tall = $small ? min($length, 12) : $length;

            if ($paint === 'blue') {
                $this->drop($canvas, $x, $y, $size + 2, $tall + 3, 'white');
            }

            $this->drop($canvas, $x, $y, $size, $tall, $paint);
        }
    }

    protected function downpour(PixelCanvas $canvas, int $shift): void
    {
        $streaks = [
            [150, 42 + $shift], [166, 40 + $shift], [182, 44 + $shift], [158, 66 + $shift], [174, 64 + $shift], [188, 70],
            [150, 90], [166, 92], [182, 96], [158, 114], [176, 118],
            [160, 136], [178, 140], [166, 160], [184, 158],
            [26, 162], [48, 164], [70, 162], [92, 164], [114, 162], [136, 164],
        ];

        foreach ($streaks as $index => [$x, $y]) {
            $canvas->line($x, $y, $x - 5, $y + 14, 'white', $index % 4 === 0 ? 4 : 3);
        }

        foreach ([[34, 180], [80, 180], [126, 180], [172, 180]] as [$x, $y]) {
            $canvas
                ->line($x - 3, $y, $x - 8, $y - 6, 'white', 2)
                ->line($x, $y - 1, $x, $y - 8, 'white', 2)
                ->line($x + 3, $y, $x + 8, $y - 6, 'white', 2);
        }
    }
}
