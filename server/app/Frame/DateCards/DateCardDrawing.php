<?php

namespace App\Frame\DateCards;

/*
 * The drawing of one date card. It paints the padding box of the card (196 pixels wide, top
 * left at 0,0); the card paints the background and the text. Cards are 192 pixels high (188
 * inside the border) and grow with the band when a widget needs more, so the canvas is 196
 * high and nothing essential goes below row 184.
 *
 * The text sits on the left and the drawing keeps CardText::margin()
 * pixels away from the widest text it can meet on its days and months.
 */
abstract class DateCardDrawing
{
    abstract public function draw(PixelCanvas $canvas): void;

    public function canvas(): PixelCanvas
    {
        $canvas = new PixelCanvas(196, 196);

        $this->draw($canvas);

        return $canvas;
    }

    /* The card colour, an ink. */
    public function background(): string
    {
        return 'black';
    }

    /** @return array{weekday: string, number: string, month: string} */
    public function textColours(): array
    {
        $text = in_array($this->background(), ['white', 'yellow'], true) ? 'black' : 'white';

        return ['weekday' => $text, 'number' => $text, 'month' => $text];
    }

    /* A CSS clip-path (canvas pixels) of a light area where the text turns black, if any. */
    public function inverseClip(): ?string
    {
        return null;
    }

    /* Whether the drawing lies behind the text on purpose (the flag of 21 juli). */
    public function coversText(): bool
    {
        return false;
    }

    /**
     * The card edges the drawing runs off on purpose (ground, a flag, a hat brim). Every other
     * edge keeps CardText::margin() pixels free, so nothing nearly touches the border.
     *
     * @return array<int, string> of top, right, bottom, left
     */
    public function bleeds(): array
    {
        return [];
    }

    /** @return array<int, int> the day numbers this card can show */
    public function days(): array
    {
        return range(1, 31);
    }

    /** @return array<int, string> the months this card can show */
    public function months(): array
    {
        return array_keys(CardText::months());
    }

    /* A heart `$width` wide whose lobes have their centres on row `$cy`. */
    protected function heart(PixelCanvas $canvas, float $cx, float $cy, float $width, ?string $paint): void
    {
        $canvas
            ->circle($cx - $width * 0.23, $cy, $width * 0.27, $paint)
            ->circle($cx + $width * 0.23, $cy, $width * 0.27, $paint)
            ->polygon([
                [$cx - $width * 0.485, $cy + $width * 0.07],
                [$cx + $width * 0.485, $cy + $width * 0.07],
                [$cx, $cy + $width * 0.62],
            ], $paint)
            ->rect(round($cx - $width * 0.3), round($cy), round($width * 0.6), round($width * 0.2), $paint);
    }

    /* A star with `$points` points, the first one up. */
    protected function star(PixelCanvas $canvas, float $cx, float $cy, float $r, ?string $paint, float $inner = 0.45, int $points = 5): void
    {
        $corners = [];

        for ($i = 0; $i < $points * 2; $i++) {
            $angle = deg2rad(-90 + $i * 180 / $points);
            $radius = $i % 2 === 0 ? $r : $r * $inner;
            $corners[] = [$cx + $radius * cos($angle), $cy + $radius * sin($angle)];
        }

        $canvas->polygon($corners, $paint);
    }

    /* A drop with its round part centred on `$cx, $cy` and its point `$length` above the centre. */
    protected function drop(PixelCanvas $canvas, float $cx, float $cy, float $r, float $length, ?string $paint): void
    {
        $angle = asin($r / $length);

        $canvas
            ->circle($cx, $cy, $r, $paint)
            ->polygon([
                [$cx, $cy - $length],
                [$cx + $r * cos($angle), $cy - $r * sin($angle)],
                [$cx - $r * cos($angle), $cy - $r * sin($angle)],
            ], $paint);
    }

    /* A snowflake: six arms of `$width` pixels with two side branches each. */
    protected function snowflake(PixelCanvas $canvas, float $cx, float $cy, float $r, ?string $paint, float $width = 2): void
    {
        for ($arm = 0; $arm < 6; $arm++) {
            $angle = deg2rad(-90 + $arm * 60);

            $canvas->line($cx, $cy, $cx + $r * cos($angle), $cy + $r * sin($angle), $paint, $width);

            foreach ([-1, 1] as $side) {
                $bx = $cx + $r * 0.55 * cos($angle);
                $by = $cy + $r * 0.55 * sin($angle);
                $branch = $angle + $side * deg2rad(45);

                $canvas->line($bx, $by, $bx + $r * 0.36 * cos($branch), $by + $r * 0.36 * sin($branch), $paint, $width);
            }
        }
    }

    /* `$count` rays between radius `$from` and `$to`, the first at `$offset` degrees. */
    protected function rays(PixelCanvas $canvas, float $cx, float $cy, float $from, float $to, int $count, float $width, ?string $paint, float $offset = 0): void
    {
        for ($ray = 0; $ray < $count; $ray++) {
            $angle = deg2rad($offset + $ray * 360 / $count);

            $canvas->line($cx + $from * cos($angle), $cy + $from * sin($angle), $cx + $to * cos($angle), $cy + $to * sin($angle), $paint, $width);
        }
    }

    /** @return array<int, array{0: float, 1: float}> an egg, narrower at the top, turned `$tilt` degrees */
    protected function eggPoints(float $cx, float $cy, float $rx, float $ry, float $tilt = 0): array
    {
        $points = [];
        $angle = deg2rad($tilt);

        for ($step = 0; $step < 64; $step++) {
            $t = 2 * M_PI * $step / 64;
            $x = $rx * sin($t) * (0.9 + 0.1 * cos($t));
            $y = $ry * cos($t);
            $points[] = [$cx + $x * cos($angle) - $y * sin($angle), $cy + $x * sin($angle) + $y * cos($angle)];
        }

        return $points;
    }

    /* A zigzag stroke from `$from` to `$to` around row `$y`. */
    protected function zigzag(PixelCanvas $canvas, float $from, float $to, float $y, float $amplitude, string $paint, float $width = 3): void
    {
        $points = [];

        for ($x = $from, $up = true; $x <= $to + $amplitude * 2; $x += $amplitude * 2, $up = ! $up) {
            $points[] = [$x, $y + ($up ? -$amplitude : $amplitude)];
        }

        $canvas->polyline($points, $paint, $width);
    }
}
