<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A red card with a big yellow hard hat for the Dag van de Arbeid. */
class LabourDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $dome = [];

        for ($angle = 180; $angle <= 360; $angle += 4) {
            $dome[] = [130 + 54 * cos(deg2rad($angle)), 134 + 58 * sin(deg2rad($angle))];
        }

        $canvas
            ->polygon($dome, 'yellow')
            ->rect(66, 132, 130, 12, 'yellow')
            ->rect(66, 144, 130, 3, 'black')
            ->rect(124, 78, 12, 54, 'black')
            ->rect(126, 78, 8, 54, 'yellow')
            ->line(104, 132, 100, 96, 'black', 3)
            ->line(156, 132, 160, 96, 'black', 3);
    }

    public function background(): string
    {
        return 'red';
    }

    public function bleeds(): array
    {
        return ['right'];
    }

    public function days(): array
    {
        return [1];
    }

    public function months(): array
    {
        return ['mei'];
    }
}
