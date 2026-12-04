<?php

namespace App\Frame\Widgets;

/*
 * The drawing of the "Zon" widget: a dotted half ellipse over a horizon line, with the sun on
 * the arc at the current share of the day. Every pixel is decided here, on the pixel grid of
 * the rendered size, so the dots stay even and the sun sits on the arc after snapping to inks.
 * Dots and the sun are centred on pixel corners, so a centre on the arc means a centred shape.
 */
class SunArc
{
    public int $width = 170;

    public int $height = 56;

    protected int $horizon = 47;

    protected int $centreX = 85;

    protected int $radiusX = 72;

    protected int $radiusY = 38;

    protected int $sunRadius = 9;

    protected int $sunRing = 2;

    protected int $dotSpacing = 10;

    /** @return array{int, int} */
    public function sunCentre(float $progress): array
    {
        return $this->pointAt(M_PI * $progress);
    }

    /**
     * The centres of the dots of the arc, evenly spaced along it, without the dots that the
     * sun covers or nearly touches.
     *
     * @return array<int, array{int, int}>
     */
    public function dots(?float $progress = null): array
    {
        $dots = $this->evenlySpacedDots();

        if ($progress === null) {
            return $dots;
        }

        [$sunX, $sunY] = $this->sunCentre($progress);

        return array_values(array_filter(
            $dots,
            fn (array $dot) => hypot($dot[0] - $sunX, $dot[1] - $sunY) > $this->sunRadius + 5,
        ));
    }

    /** @return array{line: string, ring: ?string, sun: ?string} */
    public function paths(?float $progress): array
    {
        $line = [];

        for ($x = 2; $x < $this->width - 2; $x++) {
            $line[$this->horizon - 1][$x] = true;
            $line[$this->horizon][$x] = true;
        }

        foreach ($this->dots($progress) as [$x, $y]) {
            foreach ($this->dotPixels() as [$dx, $dy]) {
                $line[$y + $dy][$x + $dx] = true;
            }
        }

        if ($progress === null) {
            return ['line' => $this->rows($line), 'ring' => null, 'sun' => null];
        }

        [$sunX, $sunY] = $this->sunCentre($progress);

        $ring = [];
        $sun = [];

        for ($y = $sunY - $this->sunRadius; $y < $sunY + $this->sunRadius; $y++) {
            for ($x = $sunX - $this->sunRadius; $x < $sunX + $this->sunRadius; $x++) {
                $distance = hypot($x + 0.5 - $sunX, $y + 0.5 - $sunY);

                if ($distance > $this->sunRadius) {
                    continue;
                }

                if ($distance > $this->sunRadius - $this->sunRing) {
                    $ring[$y][$x] = true;

                    continue;
                }

                $sun[$y][$x] = true;
            }
        }

        return ['line' => $this->rows($line), 'ring' => $this->rows($ring), 'sun' => $this->rows($sun)];
    }

    /*
     * A dot of 4 by 4 pixels without its corners, centred on a pixel corner.
     *
     * @return array<int, array{int, int}>
     */
    protected function dotPixels(): array
    {
        $pixels = [];

        for ($dy = -2; $dy < 2; $dy++) {
            for ($dx = -2; $dx < 2; $dx++) {
                if (in_array($dx, [-2, 1], true) && in_array($dy, [-2, 1], true)) {
                    continue;
                }

                $pixels[] = [$dx, $dy];
            }
        }

        return $pixels;
    }

    /** @return array<int, array{int, int}> */
    protected function evenlySpacedDots(): array
    {
        $steps = 2000;
        $points = [];
        $lengths = [0.0];

        for ($step = 0; $step <= $steps; $step++) {
            $angle = M_PI * $step / $steps;
            $points[] = [
                $this->centreX - $this->radiusX * cos($angle),
                $this->horizon - $this->radiusY * sin($angle),
            ];

            if ($step > 0) {
                $lengths[] = $lengths[$step - 1] + hypot($points[$step][0] - $points[$step - 1][0], $points[$step][1] - $points[$step - 1][1]);
            }
        }

        $count = (int) round($lengths[$steps] / $this->dotSpacing);
        $dots = [];
        $step = 0;

        for ($dot = 0; $dot <= $count; $dot++) {
            $target = $lengths[$steps] * $dot / $count;

            while ($step < $steps && $lengths[$step] < $target) {
                $step++;
            }

            $dots[] = [(int) round($points[$step][0]), (int) round($points[$step][1])];
        }

        return $dots;
    }

    /** @return array{int, int} */
    protected function pointAt(float $angle): array
    {
        return [
            (int) round($this->centreX - $this->radiusX * cos($angle)),
            (int) round($this->horizon - $this->radiusY * sin($angle)),
        ];
    }

    /** @param array<int, array<int, true>> $pixels */
    protected function rows(array $pixels): string
    {
        ksort($pixels);

        $path = '';

        foreach ($pixels as $y => $row) {
            ksort($row);

            $start = null;
            $previous = null;

            foreach (array_keys($row) as $x) {
                if ($start !== null && $x === $previous + 1) {
                    $previous = $x;

                    continue;
                }

                if ($start !== null) {
                    $path .= $this->rectangle($start, $previous, $y);
                }

                $start = $x;
                $previous = $x;
            }

            if ($start !== null) {
                $path .= $this->rectangle($start, $previous, $y);
            }
        }

        return $path;
    }

    protected function rectangle(int $from, int $to, int $y): string
    {
        $width = $to - $from + 1;

        return "M{$from} {$y}h{$width}v1h-{$width}z";
    }
}
