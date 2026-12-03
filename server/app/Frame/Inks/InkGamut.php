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
     * result, moves it in a straight line towards a grey until they can. That keeps the hue.
     * The grey lies halfway between the colour's own lightness and the lightness of the inks
     * at that hue, so a colour gives up some lightness to keep more of its chroma.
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

        $inkShare = $this->whiteShareOfInksAt(atan2($b, $a));
        $anchor = $this->neutral(($whiteShare + $inkShare) / 2);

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

    /*
     * The coloured inks ordered by hue form the rim of the gamut. Between two neighbours the
     * lightness of the rim is interpolated by hue angle, and expressed as a share of white ink.
     */
    private function whiteShareOfInksAt(float $hue): float
    {
        $rim = [];

        foreach ([Ink::Red, Ink::Yellow, Ink::Green, Ink::Blue] as $ink) {
            [$lightness, $a, $b] = $this->inks->oklab[$ink->index()];

            $rim[] = [atan2($b, $a), $lightness];
        }

        usort($rim, fn (array $first, array $second) => $first[0] <=> $second[0]);

        $rim[] = [$rim[0][0] + 2 * M_PI, $rim[0][1]];

        if ($hue < $rim[0][0]) {
            $hue += 2 * M_PI;
        }

        $lightness = $rim[0][1];

        for ($i = 1; $i < count($rim); $i++) {
            if ($hue <= $rim[$i][0]) {
                [$fromHue, $fromLightness] = $rim[$i - 1];
                $lightness = $fromLightness + ($rim[$i][1] - $fromLightness) * ($hue - $fromHue) / ($rim[$i][0] - $fromHue);

                break;
            }
        }

        $black = $this->inks->oklab[Ink::Black->index()][0] ** 3;
        $white = $this->inks->oklab[Ink::White->index()][0] ** 3;

        return max(0.0, min(1.0, ($lightness ** 3 - $black) / ($white - $black)));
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
