<?php

namespace App\Frame\DateCards;

use App\Frame\Inks\Ink;
use App\Frame\Inks\InkMix;
use InvalidArgumentException;

/*
 * A date card drawing on the pixel grid of the card. Every shape decides its pixels itself: a
 * pixel belongs to a shape when its centre lies inside it. A paint is an ink or a mix from
 * config/inks.php. The ink theme gets the six inks pixel by pixel (a mix becomes its 4 x 4
 * tile), the screen theme gets flat colours. `null` as a paint erases.
 */
class PixelCanvas
{
    protected string $pixels;

    /** @var array<int, string> */
    protected array $paints = [];

    /** @var array<string, InkMix> */
    protected array $mixes = [];

    public function __construct(
        public readonly int $width,
        public readonly int $height,
    ) {
        $this->pixels = str_repeat(chr(255), $width * $height);
    }

    public function rect(float $x, float $y, float $width, float $height, ?string $paint): self
    {
        return $this->shape(
            [$x, $y, $x + $width, $y + $height],
            fn (float $px, float $py) => $px > $x && $px < $x + $width && $py > $y && $py < $y + $height,
            $paint,
        );
    }

    public function ellipse(float $cx, float $cy, float $rx, float $ry, ?string $paint): self
    {
        return $this->shape(
            [$cx - $rx, $cy - $ry, $cx + $rx, $cy + $ry],
            fn (float $px, float $py) => (($px - $cx) / $rx) ** 2 + (($py - $cy) / $ry) ** 2 <= 1,
            $paint,
        );
    }

    public function circle(float $cx, float $cy, float $r, ?string $paint): self
    {
        return $this->ellipse($cx, $cy, $r, $r, $paint);
    }

    /* A ring of `$width` pixels inside the circle of radius `$r`, between two angles (degrees, 0 is right, clockwise). */
    public function ring(float $cx, float $cy, float $r, float $width, ?string $paint, float $from = 0, float $to = 360): self
    {
        return $this->shape(
            [$cx - $r, $cy - $r, $cx + $r, $cy + $r],
            function (float $px, float $py) use ($cx, $cy, $r, $width, $from, $to) {
                $distance = hypot($px - $cx, $py - $cy);

                if ($distance > $r || $distance <= $r - $width) {
                    return false;
                }

                $angle = fmod(rad2deg(atan2($py - $cy, $px - $cx)) + 360, 360);

                return $from <= $to
                    ? $angle >= $from && $angle <= $to
                    : $angle >= $from || $angle <= $to;
            },
            $paint,
        );
    }

    /** @param array<int, array{0: float, 1: float}> $points */
    public function polygon(array $points, ?string $paint): self
    {
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);

        return $this->shape(
            [min($xs), min($ys), max($xs), max($ys)],
            function (float $px, float $py) use ($points) {
                $inside = false;
                $count = count($points);

                for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
                    [$xi, $yi] = $points[$i];
                    [$xj, $yj] = $points[$j];

                    if (($yi > $py) !== ($yj > $py) && $px < ($xj - $xi) * ($py - $yi) / ($yj - $yi) + $xi) {
                        $inside = ! $inside;
                    }
                }

                return $inside;
            },
            $paint,
        );
    }

    /* A stroke with round ends: every pixel within half the width of the segment. */
    public function line(float $x1, float $y1, float $x2, float $y2, ?string $paint, float $width = 2): self
    {
        $half = $width / 2;

        return $this->shape(
            [min($x1, $x2) - $half, min($y1, $y2) - $half, max($x1, $x2) + $half, max($y1, $y2) + $half],
            function (float $px, float $py) use ($x1, $y1, $x2, $y2, $half) {
                $dx = $x2 - $x1;
                $dy = $y2 - $y1;
                $lengthSquared = $dx * $dx + $dy * $dy;
                $t = $lengthSquared == 0 ? 0 : max(0, min(1, (($px - $x1) * $dx + ($py - $y1) * $dy) / $lengthSquared));

                return hypot($px - ($x1 + $t * $dx), $py - ($y1 + $t * $dy)) <= $half;
            },
            $paint,
        );
    }

    /** @param array<int, array{0: float, 1: float}> $points */
    public function polyline(array $points, ?string $paint, float $width = 2): self
    {
        for ($i = 1; $i < count($points); $i++) {
            $this->line($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1], $paint, $width);
        }

        return $this;
    }

    /*
     * Hand placed pixels: every character of a row is one pixel, the legend maps characters to
     * paints, other characters leave the pixel alone.
     *
     * @param array<int, string> $rows
     * @param array<string, ?string> $legend
     */
    public function pixels(int $x, int $y, array $rows, array $legend): self
    {
        foreach ($rows as $row => $line) {
            foreach (str_split($line) as $column => $character) {
                if (array_key_exists($character, $legend)) {
                    $this->set($x + $column, $y + $row, $legend[$character]);
                }
            }
        }

        return $this;
    }

    /*
     * Draws `$paint` around every pixel that holds one of the `$around` paints, `$width` pixels
     * wide (a square brush), on empty pixels only.
     *
     * @param array<int, string> $around
     */
    public function outline(string $paint, array $around, int $width = 2): self
    {
        $indexes = array_map(fn (string $name) => $this->paintIndex($name), $around);
        $targets = [];

        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                if (ord($this->pixels[$y * $this->width + $x]) === 255 && $this->near($x, $y, $width, $indexes)) {
                    $targets[] = [$x, $y];
                }
            }
        }

        foreach ($targets as [$x, $y]) {
            $this->set($x, $y, $paint);
        }

        return $this;
    }

    /* Runs `$draw` on an empty layer, keeps only what lands on the shapes `$base` drew there, and lays the result on this canvas. */
    public function clipped(callable $base, callable $draw): self
    {
        $layer = new self($this->width, $this->height);

        $base($layer);

        $mask = $layer->pixels;

        $draw($layer);

        for ($i = 0; $i < strlen($mask); $i++) {
            if (ord($mask[$i]) !== 255 && ord($layer->pixels[$i]) !== 255) {
                $this->pixels[$i] = chr($this->paintIndex($layer->paints[ord($layer->pixels[$i])]));
            }
        }

        return $this;
    }

    /* The paint of a pixel, or null when it is empty. */
    public function paintAt(int $x, int $y): ?string
    {
        $value = ord($this->pixels[$y * $this->width + $x]);

        return $value === 255 ? null : $this->paints[$value];
    }

    /* The ink the panel shows at a pixel: a mix resolves to its tile. */
    public function inkAt(int $x, int $y): ?Ink
    {
        $paint = $this->paintAt($x, $y);

        if ($paint === null) {
            return null;
        }

        return $this->isInk($paint) ? Ink::fromConfigKey($paint) : $this->mix($paint)->inkAt($x, $y);
    }

    /* One path per ink in the canonical colours, built from horizontal runs. */
    public function inkSvg(): string
    {
        $rows = [];

        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                $rows[$y][$x] = $this->inkAt($x, $y)?->canonicalColour();
            }
        }

        return $this->paths($rows);
    }

    /* One path per paint in its screen colour: inks as designed, mixes as their flat target colour. */
    public function screenSvg(): string
    {
        $rows = [];

        for ($y = 0; $y < $this->height; $y++) {
            for ($x = 0; $x < $this->width; $x++) {
                $paint = $this->paintAt($x, $y);
                $rows[$y][$x] = $paint === null ? null : self::screenColour($paint);
            }
        }

        return $this->paths($rows);
    }

    /* Whether any pixel is painted inside the rectangle (inclusive edges, clipped to the canvas). */
    public function paintedIn(int $left, int $top, int $right, int $bottom): bool
    {
        for ($y = max(0, $top); $y <= min($this->height - 1, $bottom); $y++) {
            for ($x = max(0, $left); $x <= min($this->width - 1, $right); $x++) {
                if (ord($this->pixels[$y * $this->width + $x]) !== 255) {
                    return true;
                }
            }
        }

        return false;
    }

    /* The colour of an ink or a mix in the screen theme. */
    public static function screenColour(string $paint): string
    {
        return match ($paint) {
            'white' => '#FFFFFF',
            'black' => '#1F1D1A',
            'red' => '#C8402F',
            'yellow' => '#E7B928',
            'blue' => '#2D5FB0',
            'green' => '#4E9A5E',
            default => config("inks.mixes.{$paint}.target") ?? throw new InvalidArgumentException("`{$paint}` is neither an ink nor a mix."),
        };
    }

    /** @param array<int, array<int, ?string>> $rows */
    protected function paths(array $rows): string
    {
        $runs = [];

        foreach ($rows as $y => $row) {
            $x = 0;

            while ($x < $this->width) {
                $colour = $row[$x];
                $start = $x;

                while ($x < $this->width && $row[$x] === $colour) {
                    $x++;
                }

                if ($colour !== null) {
                    $length = $x - $start;
                    $runs[$colour] = ($runs[$colour] ?? '')."M{$start} {$y}h{$length}v1h-{$length}z";
                }
            }
        }

        ksort($runs);

        return collect($runs)
            ->map(fn (string $d, string $colour) => "<path fill=\"{$colour}\" d=\"{$d}\"></path>")
            ->implode('');
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $bounds
     * @param  callable(float, float): bool  $contains
     */
    protected function shape(array $bounds, callable $contains, ?string $paint): self
    {
        [$left, $top, $right, $bottom] = $bounds;

        for ($y = max(0, (int) floor($top)); $y < min($this->height, (int) ceil($bottom) + 1); $y++) {
            for ($x = max(0, (int) floor($left)); $x < min($this->width, (int) ceil($right) + 1); $x++) {
                if ($contains($x + 0.5, $y + 0.5)) {
                    $this->set($x, $y, $paint);
                }
            }
        }

        return $this;
    }

    protected function set(int $x, int $y, ?string $paint): void
    {
        if ($x < 0 || $y < 0 || $x >= $this->width || $y >= $this->height) {
            return;
        }

        $this->pixels[$y * $this->width + $x] = $paint === null ? chr(255) : chr($this->paintIndex($paint));
    }

    protected function paintIndex(string $paint): int
    {
        $index = array_search($paint, $this->paints, true);

        if ($index !== false) {
            return $index;
        }

        if (! $this->isInk($paint)) {
            $this->mix($paint);
        }

        $this->paints[] = $paint;

        return count($this->paints) - 1;
    }

    protected function isInk(string $paint): bool
    {
        return in_array($paint, ['white', 'black', 'red', 'yellow', 'blue', 'green'], true);
    }

    protected function mix(string $paint): InkMix
    {
        $config = config("inks.mixes.{$paint}") ?? throw new InvalidArgumentException("`{$paint}` is neither an ink nor a mix.");

        return $this->mixes[$paint] ??= InkMix::fromConfig($config);
    }

    /** @param array<int, int> $indexes */
    protected function near(int $x, int $y, int $width, array $indexes): bool
    {
        for ($ny = max(0, $y - $width); $ny <= min($this->height - 1, $y + $width); $ny++) {
            for ($nx = max(0, $x - $width); $nx <= min($this->width - 1, $x + $width); $nx++) {
                if (in_array(ord($this->pixels[$ny * $this->width + $nx]), $indexes, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
