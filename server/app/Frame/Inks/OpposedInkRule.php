<?php

namespace App\Frame\Inks;

/*
 * Error diffusion takes the nearest ink for every pixel, and the nearest ink is not always a
 * good partner in a mix. The green ink is the palette's only mid grey, so skin was mixed from
 * red and green dots that cancel each other's colour into a muddy brown, which reads as grain.
 * This rule leaves out every coloured ink whose hue lies more than `oppositeHueAngle` away from
 * the hue of the colour to mix, as long as the remaining inks can still mix that colour. The
 * black and the white ink always stay. Colours with less chroma than `minimumChroma` have no
 * reliable hue and may use every ink.
 */
final class OpposedInkRule
{
    /** @var array<string, InkGamut> */
    private array $gamuts = [];

    public function __construct(
        private readonly InkGamut $gamut,
        private readonly float $oppositeHueAngle,
        private readonly float $minimumChroma,
    ) {}

    /**
     * The hue of a colour is its Oklab a and b, unless `$offset` gives them: the colour's
     * offset from the panel's own grey at its lightness. The black ink is bluish, so a dark
     * brown lies close to plain black in Oklab and would count as a grey that may use every
     * ink; measured from the panel grey it is clearly warm.
     *
     * @param  array{0: float, 1: float, 2: float}  $linear  a colour inside the gamut
     * @param  ?array{0: float, 1: float}  $offset  Oklab a and b relative to the panel grey
     * @return array<int, int> ink indices
     */
    public function inksFor(array $linear, ?array $offset = null): array
    {
        $all = array_keys($this->gamut->inks->linear);

        [, $a, $b] = $offset === null ? Colour::linearToOklab(...$linear) : [0.0, ...$offset];
        $chroma = hypot($a, $b);

        if ($chroma < $this->minimumChroma) {
            return $all;
        }

        $kept = array_values(array_filter($all, fn (int $index) => ! $this->opposes($index, $a / $chroma, $b / $chroma)));

        if (count($kept) === count($all)) {
            return $all;
        }

        return $this->gamutOf($kept)->contains($linear) ? $kept : $all;
    }

    private function opposes(int $index, float $directionA, float $directionB): bool
    {
        if ($index === Ink::White->index() || $index === Ink::Black->index()) {
            return false;
        }

        [, $a, $b] = $this->gamut->inks->oklab[$index];

        return ($a * $directionA + $b * $directionB) / hypot($a, $b) < cos(deg2rad($this->oppositeHueAngle));
    }

    /** @param array<int, int> $indices */
    private function gamutOf(array $indices): InkGamut
    {
        return $this->gamuts[implode(',', $indices)] ??= new InkGamut($this->gamut->inks->only($indices));
    }
}
