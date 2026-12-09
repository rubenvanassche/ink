<?php

namespace App\Frame\DateCards;

/*
 * The drawing of a card as the page needs it, made once per card and process. A drawing
 * always gives the same pixels, and the year page shows the same card up to 30 times.
 */
class DateCardArt
{
    /** @var array<string, self> */
    protected static array $made = [];

    /** @param array{weekday: string, number: string, month: string} $textColours */
    public function __construct(
        public int $width,
        public int $height,
        public string $screenSvg,
        public string $inkSvg,
        public string $background,
        public array $textColours,
        public ?string $inverseClip,
    ) {}

    public static function for(Decoration $decoration): self
    {
        return self::$made[$decoration->value] ??= self::make($decoration);
    }

    protected static function make(Decoration $decoration): self
    {
        $drawing = $decoration->drawing();
        $canvas = $drawing->canvas();

        return new self(
            $canvas->width,
            $canvas->height,
            $canvas->screenSvg(),
            $canvas->inkSvg(),
            $drawing->background(),
            $drawing->textColours(),
            $drawing->inverseClip(),
        );
    }
}
