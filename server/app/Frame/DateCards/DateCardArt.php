<?php

namespace App\Frame\DateCards;

/* A drawing as the date card component needs it (Decoration::art() makes it once per card). */
class DateCardArt
{
    public function __construct(
        public int $width,
        public int $height,
        public string $screenSvg,
        public string $inkSvg,
        public string $background,
        public ?string $inverseClip,
    ) {}

    public static function for(DateCardDrawing $drawing): self
    {
        $canvas = $drawing->canvas();

        return new self($canvas->width, $canvas->height, $canvas->screenSvg(), $canvas->inkSvg(), $drawing->background(), $drawing->inverseClip());
    }
}
