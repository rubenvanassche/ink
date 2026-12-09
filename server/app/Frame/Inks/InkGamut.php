<?php

namespace App\Frame\Inks;

/*
 * The colours the panel can show: every mix of the six inks, which is the convex hull of the
 * inks in linear RGB. All colours are relative to the white ink, so the white ink is (1, 1, 1).
 */
final class InkGamut
{
    /** @var array<int, array{0: float, 1: float, 2: float, 3: float}> outward normal and offset per face */
    private array $faces = [];

    /** @var array<int, array{0: float, 1: float}> cusp per degree of hue */
    private array $cusps = [];

    public function __construct(public readonly InkPalette $inks)
    {
        $points = array_values($inks->linear);
        $count = count($points);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                for ($k = $j + 1; $k < $count; $k++) {
                    $this->addFaceIfOnHull($points, $points[$i], $points[$j], $points[$k]);
                }
            }
        }
    }

    /** @param array{0: float, 1: float, 2: float} $linear */
    public function contains(array $linear): bool
    {
        foreach ($this->faces as [$x, $y, $z, $offset]) {
            if ($x * $linear[0] + $y * $linear[1] + $z * $linear[2] - $offset > 1e-7) {
                return false;
            }
        }

        return true;
    }

    /**
     * The panel's own grey: the mix of black and white ink with this share of white ink.
     *
     * @return array{0: float, 1: float, 2: float} Oklab
     */
    public function neutral(float $whiteShare): array
    {
        $black = $this->inks->linear[Ink::Black->index()];
        $white = $this->inks->linear[Ink::White->index()];

        return Colour::linearToOklab(
            $black[0] + $whiteShare * ($white[0] - $black[0]),
            $black[1] + $whiteShare * ($white[1] - $black[1]),
            $black[2] + $whiteShare * ($white[2] - $black[2]),
        );
    }

    /**
     * Adds a colour offset (Oklab a and b) to the panel grey and, when the inks cannot mix the
     * result, moves it in a straight line towards a grey at the lightness of the cusp (the
     * most colourful mix the inks reach at that hue) until they can. That keeps the hue, and
     * a colour gives up lightness rather than chroma.
     *
     * @return array{0: float, 1: float, 2: float} linear RGB
     */
    public function fit(float $whiteShare, float $a, float $b): array
    {
        [$lightness, $greyA, $greyB] = $this->neutral($whiteShare);

        $wanted = [$lightness, $greyA + $a, $greyB + $b];
        $linear = Colour::oklabToLinear(...$wanted);

        if ($this->contains($linear)) {
            return $linear;
        }

        $anchor = [$this->cuspAt(atan2($b, $a))[0], $greyA, $greyB];

        $inside = 0.0;
        $outside = 1.0;

        for ($step = 0; $step < 12; $step++) {
            $share = ($inside + $outside) / 2;

            $this->contains($this->between($anchor, $wanted, $share))
                ? $inside = $share
                : $outside = $share;
        }

        return $this->between($anchor, $wanted, $inside);
    }

    /**
     * The most colourful mix of the inks at a hue, found once per degree and interpolated in
     * between. The cusp is not where the hue lies between two inks: mixes of the yellow and the
     * green ink are much darker and greyer than both, so the cusp of yellow green lies near the
     * lightness of the green ink.
     *
     * @return array{0: float, 1: float} Oklab lightness and chroma
     */
    public function cuspAt(float $hue): array
    {
        if ($this->cusps === []) {
            for ($degree = 0; $degree <= 360; $degree++) {
                $this->cusps[$degree] = $this->findCusp(deg2rad($degree));
            }
        }

        $degree = fmod(rad2deg($hue) + 360, 360);
        $low = (int) floor($degree);
        $share = $degree - $low;

        return [
            $this->cusps[$low][0] + $share * ($this->cusps[$low + 1][0] - $this->cusps[$low][0]),
            $this->cusps[$low][1] + $share * ($this->cusps[$low + 1][1] - $this->cusps[$low][1]),
        ];
    }

    /** @return array{0: float, 1: float} */
    private function findCusp(float $hue): array
    {
        $low = $this->inks->oklab[Ink::Black->index()][0];
        $high = $this->inks->oklab[Ink::White->index()][0];
        $ratio = (sqrt(5) - 1) / 2;

        for ($step = 0; $step < 24; $step++) {
            $first = $high - $ratio * ($high - $low);
            $second = $low + $ratio * ($high - $low);

            $this->chromaAt($first, $hue) < $this->chromaAt($second, $hue)
                ? $low = $first
                : $high = $second;
        }

        $lightness = ($low + $high) / 2;

        return [$lightness, $this->chromaAt($lightness, $hue)];
    }

    private function chromaAt(float $lightness, float $hue): float
    {
        $inside = 0.0;
        $outside = 0.4;

        for ($step = 0; $step < 14; $step++) {
            $chroma = ($inside + $outside) / 2;

            $this->contains(Colour::oklabToLinear($lightness, $chroma * cos($hue), $chroma * sin($hue)))
                ? $inside = $chroma
                : $outside = $chroma;
        }

        return $inside;
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $from  Oklab
     * @param  array{0: float, 1: float, 2: float}  $to  Oklab
     * @return array{0: float, 1: float, 2: float} linear RGB
     */
    private function between(array $from, array $to, float $share): array
    {
        return Colour::oklabToLinear(
            $from[0] + $share * ($to[0] - $from[0]),
            $from[1] + $share * ($to[1] - $from[1]),
            $from[2] + $share * ($to[2] - $from[2]),
        );
    }

    /**
     * @param  array<int, array{0: float, 1: float, 2: float}>  $points
     * @param  array{0: float, 1: float, 2: float}  $p
     * @param  array{0: float, 1: float, 2: float}  $q
     * @param  array{0: float, 1: float, 2: float}  $r
     */
    private function addFaceIfOnHull(array $points, array $p, array $q, array $r): void
    {
        $u = [$q[0] - $p[0], $q[1] - $p[1], $q[2] - $p[2]];
        $v = [$r[0] - $p[0], $r[1] - $p[1], $r[2] - $p[2]];
        $normal = [$u[1] * $v[2] - $u[2] * $v[1], $u[2] * $v[0] - $u[0] * $v[2], $u[0] * $v[1] - $u[1] * $v[0]];
        $length = sqrt($normal[0] ** 2 + $normal[1] ** 2 + $normal[2] ** 2);

        if ($length < 1e-9) {
            return;
        }

        $normal = [$normal[0] / $length, $normal[1] / $length, $normal[2] / $length];
        $offset = $normal[0] * $p[0] + $normal[1] * $p[1] + $normal[2] * $p[2];

        $above = 0;
        $below = 0;

        foreach ($points as $point) {
            $side = $normal[0] * $point[0] + $normal[1] * $point[1] + $normal[2] * $point[2] - $offset;

            if ($side > 1e-9) {
                $above++;
            }

            if ($side < -1e-9) {
                $below++;
            }
        }

        if ($above === 0) {
            $this->faces[] = [...$normal, $offset];
        }

        if ($below === 0 && $above > 0) {
            $this->faces[] = [-$normal[0], -$normal[1], -$normal[2], -$offset];
        }
    }
}
