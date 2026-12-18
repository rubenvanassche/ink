<?php

namespace App\Frame\DateCards\Drawings;

use App\Frame\DateCards\DateCardDrawing;
use App\Frame\DateCards\PixelCanvas;

/* A red card with one big white heart and two small ones. */
class ValentineDrawing extends DateCardDrawing
{
    public function draw(PixelCanvas $canvas): void
    {
        $this->heart($canvas, 154, 112, 66, 'white');
        $this->heart($canvas, 176, 54, 24, 'white');
        $this->heart($canvas, 104, 168, 20, 'white');
    }

    public function background(): string
    {
        return 'red';
    }

    public function days(): array
    {
        return [14];
    }

    public function months(): array
    {
        return ['februari'];
    }
}
