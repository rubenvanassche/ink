<?php

namespace App\Frame\Inks;

final class InkPalette
{
    /** @var array<int, array{0: float, 1: float, 2: float}> */
    public readonly array $linear;

    /** @var array<int, array{0: float, 1: float, 2: float}> */
    public readonly array $oklab;

    /**
     * @param  array<int, array{0: int, 1: int, 2: int}>  $srgb  keyed by ink index
     * @param  ?array<int, array{0: float, 1: float, 2: float}>  $exactLinear  keyed by ink index, may exceed screen white
     */
    public function __construct(public readonly array $srgb, ?array $exactLinear = null)
    {
        $linear = [];
        $oklab = [];

        foreach ($srgb as $index => [$r, $g, $b]) {
            $linear[$index] = $exactLinear[$index] ?? [Colour::srgbToLinear($r), Colour::srgbToLinear($g), Colour::srgbToLinear($b)];
            $oklab[$index] = Colour::linearToOklab(...$linear[$index]);
        }

        $this->linear = $linear;
        $this->oklab = $oklab;
    }

    public static function measured(): self
    {
        return self::fromHex(fn (Ink $ink) => config("inks.palette.{$ink->configKey()}"));
    }

    public static function canonical(): self
    {
        return self::fromHex(fn (Ink $ink) => $ink->canonicalColour());
    }

    /*
     * The measured palette looks dark on a monitor, because the eye adapts to the paper white
     * of the panel and not to the white of the screen. This scales every ink per channel in
     * linear light so that the white ink becomes screen white. The linear values stay exact
     * (the yellow ink reflects more red than the white ink), only the sRGB values are clipped.
     */
    public function adaptedToWhite(): self
    {
        $white = $this->linear[Ink::White->index()];

        $linear = array_map(fn (array $ink) => [
            $ink[0] / $white[0],
            $ink[1] / $white[1],
            $ink[2] / $white[2],
        ], $this->linear);

        $srgb = array_map(fn (array $ink) => [
            Colour::linearToSrgb($ink[0]),
            Colour::linearToSrgb($ink[1]),
            Colour::linearToSrgb($ink[2]),
        ], $linear);

        return new self($srgb, $linear);
    }

    /** @param array<int, int> $indices */
    public function only(array $indices): self
    {
        $keep = array_flip($indices);

        return new self(array_intersect_key($this->srgb, $keep), array_intersect_key($this->linear, $keep));
    }

    public function nearest(float $lightness, float $a, float $b, float $chromaWeight = 1.0): int
    {
        $nearest = 0;
        $nearestDistance = INF;

        foreach ($this->oklab as $index => [$inkLightness, $inkA, $inkB]) {
            $distance = ($lightness - $inkLightness) ** 2 + $chromaWeight * (($a - $inkA) ** 2 + ($b - $inkB) ** 2);

            if ($distance < $nearestDistance) {
                $nearest = $index;
                $nearestDistance = $distance;
            }
        }

        return $nearest;
    }

    private static function fromHex(callable $hexForInk): self
    {
        $srgb = [];

        foreach (Ink::cases() as $ink) {
            $srgb[$ink->index()] = Colour::hexToSrgb($hexForInk($ink));
        }

        return new self($srgb);
    }
}
