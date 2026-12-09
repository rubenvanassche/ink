<?php

namespace App\Frame\Inks;

final class Colour
{
    /** @var array<int, float> */
    private static array $linearTable = [];

    /** @return array{0: int, 1: int, 2: int} */
    public static function hexToSrgb(string $hex): array
    {
        $value = hexdec(ltrim($hex, '#'));

        return [($value >> 16) & 0xFF, ($value >> 8) & 0xFF, $value & 0xFF];
    }

    public static function srgbToLinear(int $value): float
    {
        if (self::$linearTable === []) {
            for ($i = 0; $i < 256; $i++) {
                $channel = $i / 255;

                self::$linearTable[$i] = $channel <= 0.04045
                    ? $channel / 12.92
                    : (($channel + 0.055) / 1.055) ** 2.4;
            }
        }

        return self::$linearTable[$value];
    }

    public static function linearToSrgb(float $value): int
    {
        $value = max(0.0, min(1.0, $value));

        $channel = $value <= 0.0031308
            ? $value * 12.92
            : 1.055 * $value ** (1 / 2.4) - 0.055;

        return (int) round($channel * 255);
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function linearToOklab(float $r, float $g, float $b): array
    {
        $l = self::cubeRoot(0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b);
        $m = self::cubeRoot(0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b);
        $s = self::cubeRoot(0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b);

        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function oklabToLinear(float $lightness, float $a, float $b): array
    {
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    /**
     * The cone responses Oklab starts from, before the cube root. A grey has three equal values.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function linearToLms(float $r, float $g, float $b): array
    {
        return [
            0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b,
            0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b,
            0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b,
        ];
    }

    /** @return array{0: float, 1: float, 2: float} */
    public static function lmsToLinear(float $l, float $m, float $s): array
    {
        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    private static function cubeRoot(float $value): float
    {
        return $value < 0 ? -((-$value) ** (1 / 3)) : $value ** (1 / 3);
    }
}
