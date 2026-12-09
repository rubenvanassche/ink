<?php

namespace App\Frame\Inks;

use GdImage;

/*
 * Takes part of a warm or cold light cast out of the light, nearly grey parts of a photo,
 * leaving faces and skin alone (docs/ARCHITECTURE.md, "Photo dithering").
 */
final class WhiteBalance
{
    /** @param array{0: float, 1: float, 2: float} $gains */
    public function __construct(
        public readonly array $gains = [1.0, 1.0, 1.0],
        public readonly bool $keepsSkin = false,
    ) {}

    /**
     * @param  array<int, array{0: int, 1: int, 2: int, 3: int}>  $faceBoxes  left, top, right and bottom in pixels of the image
     * @param  array<string, mixed>  $settings  the dither settings
     */
    public static function measure(GdImage $image, array $faceBoxes, array $settings): self
    {
        $strength = (float) ($settings['white_balance'] ?? 0.0);

        if ($strength <= 0.0) {
            return new self;
        }

        return new self(
            self::gains($image, $faceBoxes, $strength, (float) $settings['white_balance_max_shift']),
            (bool) ($settings['white_balance_keeps_skin'] ?? false),
        );
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $linear
     * @return array{0: float, 1: float, 2: float} Oklab
     */
    public function apply(array $linear): array
    {
        [$lightness, $a, $b] = Colour::linearToOklab(...$linear);

        if ($this->gains === [1.0, 1.0, 1.0]) {
            return [$lightness, $a, $b];
        }

        [$l, $m, $s] = Colour::linearToLms(...$linear);
        [$balancedLightness, $balancedA, $balancedB] = Colour::linearToOklab(...array_map(
            fn (float $channel) => max(0.0, $channel),
            Colour::lmsToLinear($l * $this->gains[0], $m * $this->gains[1], $s * $this->gains[2]),
        ));

        $kept = $this->keepsSkin ? self::skinShare($a, $b) : 0.0;

        return [
            $balancedLightness + $kept * ($lightness - $balancedLightness),
            $balancedA + $kept * ($a - $balancedA),
            $balancedB + $kept * ($b - $balancedB),
        ];
    }

    /*
     * How much a colour looks like skin: 1 at the hue of skin (Oklab hue 30 to 50 degrees) with
     * some chroma, nothing from 30 degrees further on or below chroma 0.02. A cream wall
     * (hue 75 to 90) still gets the white balance.
     */
    private static function skinShare(float $a, float $b): float
    {
        $chroma = hypot($a, $b);
        $distance = max(0.0, abs(rad2deg(atan2($b, $a)) - 40) - 10);

        return max(0.0, 1 - $distance / 30) * max(0.0, min(1.0, ($chroma - 0.02) / 0.02));
    }

    /**
     * @param  array<int, array{0: int, 1: int, 2: int, 3: int}>  $faceBoxes
     * @return array{0: float, 1: float, 2: float}
     */
    private static function gains(GdImage $image, array $faceBoxes, float $strength, float $maxShift): array
    {
        $sum = [0.0, 0.0, 0.0];
        $count = 0;
        $samples = 0;

        foreach (self::samples($image) as [$x, $y, $linear]) {
            $samples++;

            if (self::inBoxes($x, $y, $faceBoxes)) {
                continue;
            }

            [$lightness, $a, $b] = Colour::linearToOklab(...$linear);

            if ($lightness < 0.5 || $lightness > 0.97 || hypot($a, $b) > 0.06 || self::skinShare($a, $b) > 0.5) {
                continue;
            }

            $sum[0] += $linear[0];
            $sum[1] += $linear[1];
            $sum[2] += $linear[2];
            $count++;
        }

        if ($count < 0.02 * $samples) {
            return [1.0, 1.0, 1.0];
        }

        $mean = [$sum[0] / $count, $sum[1] / $count, $sum[2] / $count];
        [$lightness, $a, $b] = Colour::linearToOklab(...$mean);

        $warmA = cos(deg2rad(80));
        $warmB = sin(deg2rad(80));
        $cast = $a * $warmA + $b * $warmB;
        $shift = max(-$maxShift, min($maxShift, $strength * $cast));

        if (abs($shift) < 1e-4) {
            return [1.0, 1.0, 1.0];
        }

        $wanted = Colour::linearToLms(...Colour::oklabToLinear($lightness, $a - $shift * $warmA, $b - $shift * $warmB));

        return array_map(
            fn (float $wantedResponse, float $response) => $wantedResponse / $response,
            $wanted,
            Colour::linearToLms(...$mean),
        );
    }

    /** @return iterable<int, array{0: int, 1: int, 2: array{0: float, 1: float, 2: float}}> every fourth pixel in both directions */
    private static function samples(GdImage $image): iterable
    {
        $width = imagesx($image);
        $height = imagesy($image);

        for ($y = 2; $y < $height; $y += 4) {
            for ($x = 2; $x < $width; $x += 4) {
                $colour = imagecolorat($image, $x, $y);

                yield [$x, $y, [
                    Colour::srgbToLinear(($colour >> 16) & 0xFF),
                    Colour::srgbToLinear(($colour >> 8) & 0xFF),
                    Colour::srgbToLinear($colour & 0xFF),
                ]];
            }
        }
    }

    /** @param array<int, array{0: int, 1: int, 2: int, 3: int}> $boxes */
    private static function inBoxes(int $x, int $y, array $boxes): bool
    {
        foreach ($boxes as [$left, $top, $right, $bottom]) {
            if ($x >= $left && $x < $right && $y >= $top && $y < $bottom) {
                return true;
            }
        }

        return false;
    }
}
