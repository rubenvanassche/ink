<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* The whole card is the Belgian flag; the text turns black on the yellow band. */
class NationalDayDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $canvas
            ->rect(65, 0, 66, 196, 'yellow')
            ->rect(131, 0, 65, 196, 'red');
    }

    public function inverseClip(): ?string
    {
        return 'inset(0 65px 0 65px)';
    }

    public function coversText(): bool
    {
        return true;
    }

    public function bleeds(): array
    {
        return ['top', 'right', 'bottom', 'left'];
    }

    public function days(): array
    {
        return [21];
    }

    public function months(): array
    {
        return ['juli'];
    }
}
