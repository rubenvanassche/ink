<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Colour;
use App\Frame\Inks\InkGamut;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use GdImage;
use RuntimeException;

class DitherPhotoAction
{
    public function execute(string $photoPath, int $width, int $height): InkMap
    {
        $image = $this->coverCrop($this->read($photoPath), $width, $height);

        return new InkMap($width, $height, $this->diffuse($image, InkPalette::measured()));
    }

    private function read(string $photoPath): GdImage
    {
        $contents = @file_get_contents($photoPath);
        $image = $contents === false ? false : @imagecreatefromstring($contents);

        if ($image === false) {
            throw new RuntimeException("Could not read photo `{$photoPath}`.");
        }

        return $image;
    }

    private function coverCrop(GdImage $source, int $width, int $height): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = max($width / $sourceWidth, $height / $sourceHeight);

        $cropWidth = min($sourceWidth, (int) round($width / $scale));
        $cropHeight = min($sourceHeight, (int) round($height / $scale));

        $cropped = imagecreatetruecolor($width, $height);

        imagecopyresampled(
            $cropped,
            $source,
            0,
            0,
            intdiv($sourceWidth - $cropWidth, 2),
            intdiv($sourceHeight - $cropHeight, 2),
            $width,
            $height,
            $cropWidth,
            $cropHeight,
        );

        return $cropped;
    }

    /*
     * Error diffusion in linear RGB relative to the white ink, serpentine, with the Stucki
     * kernel. Its wide spread keeps the error small, so skin and skies stay calm and the
     * error does not build up into a line of dots at the edge of a dark area. Every target is
     * a colour the inks can mix (see target()), so the average of the dots matches it.
     */
    private function diffuse(GdImage $image, InkPalette $palette): string
    {
        $width = imagesx($image);
        $height = imagesy($image);

        $inks = $palette->adaptedToWhite();
        $chromaWeight = (float) config('inks.dither.chroma_weight');
        $table = $this->targetTable(new InkGamut($inks));
        $kernel = [
            [1, 0, 8 / 42], [2, 0, 4 / 42],
            [-2, 1, 2 / 42], [-1, 1, 4 / 42], [0, 1, 8 / 42], [1, 1, 4 / 42], [2, 1, 2 / 42],
            [-2, 2, 1 / 42], [-1, 2, 2 / 42], [0, 2, 4 / 42], [1, 2, 2 / 42], [2, 2, 1 / 42],
        ];

        $lowest = [];
        $highest = [];

        foreach ([0, 1, 2] as $channel) {
            $lowest[$channel] = min(array_column($inks->linear, $channel));
            $highest[$channel] = max(array_column($inks->linear, $channel));
        }

        $pixels = str_repeat("\x00", $width * $height);
        $emptyRow = array_fill(0, 3 * ($width + 4), 0.0);
        $errorRows = [$emptyRow, $emptyRow, $emptyRow];

        for ($y = 0; $y < $height; $y++) {
            $step = $y % 2 === 0 ? 1 : -1;
            $x = $step === 1 ? 0 : $width - 1;

            for ($i = 0; $i < $width; $i++, $x += $step) {
                $target = $this->lookUp($table, imagecolorat($image, $x, $y));
                $e = 3 * ($x + 2);

                $wanted = [];

                foreach ($target as $channel => $value) {
                    $wanted[$channel] = max($lowest[$channel], min($highest[$channel], $value + $errorRows[0][$e + $channel]));
                }

                $ink = $inks->nearest(...Colour::linearToOklab(...$wanted), chromaWeight: $chromaWeight);
                $pixels[$y * $width + $x] = chr($ink);

                $error = [
                    $wanted[0] - $inks->linear[$ink][0],
                    $wanted[1] - $inks->linear[$ink][1],
                    $wanted[2] - $inks->linear[$ink][2],
                ];

                foreach ($kernel as [$dx, $dy, $weight]) {
                    $neighbour = $x + $dx * $step;

                    if ($neighbour < 0 || $neighbour >= $width) {
                        continue;
                    }

                    $n = 3 * ($neighbour + 2);

                    $errorRows[$dy][$n] += $error[0] * $weight;
                    $errorRows[$dy][$n + 1] += $error[1] * $weight;
                    $errorRows[$dy][$n + 2] += $error[2] * $weight;
                }
            }

            array_shift($errorRows);
            $errorRows[] = $emptyRow;
        }

        return $pixels;
    }

    /**
     * The target of every photo colour is computed on a 33 x 33 x 33 grid of sRGB values and
     * interpolated in between. A mix of colours inside the gamut stays inside it, so the
     * interpolated targets can still be mixed from the inks.
     *
     * @return array<int, float> three linear channels per grid point
     */
    private function targetTable(InkGamut $gamut): array
    {
        $contrast = (float) config('inks.dither.contrast');
        $saturation = (float) config('inks.dither.saturation');

        $table = [];

        for ($r = 0; $r <= 32; $r++) {
            for ($g = 0; $g <= 32; $g++) {
                for ($b = 0; $b <= 32; $b++) {
                    array_push($table, ...$this->target($gamut, [$r * 255 / 32, $g * 255 / 32, $b * 255 / 32], $contrast, $saturation));
                }
            }
        }

        return $table;
    }

    /**
     * The panel colour a photo colour should become. Lightness goes through a gentle S curve
     * (more contrast in the middle, soft roll off at both ends instead of clipping) and is
     * mapped onto the panel's own grey between the black and the white ink. The colour (Oklab
     * a and b) gets the saturation boost and is added on top, then the gamut takes away chroma
     * (and some lightness) at constant hue until the inks can mix it.
     *
     * @param  array{0: float, 1: float, 2: float}  $srgb  0 to 255
     * @return array{0: float, 1: float, 2: float} linear RGB relative to the white ink
     */
    private function target(InkGamut $gamut, array $srgb, float $contrast, float $saturation): array
    {
        [$lightness, $a, $b] = Colour::linearToOklab(...array_map(
            fn (float $channel) => Colour::srgbToLinear((int) round($channel)),
            $srgb,
        ));

        $curve = 2 * ($contrast - 1);
        $lightness = max(0.0, min(1.0, $lightness));
        $lightness = (1 - $curve) * $lightness + $curve * $lightness * $lightness * (3 - 2 * $lightness);

        return $gamut->fit($lightness ** 3, $a * $saturation, $b * $saturation);
    }

    /**
     * @param  array<int, float>  $table
     * @return array{0: float, 1: float, 2: float}
     */
    private function lookUp(array $table, int $colour): array
    {
        $r = (($colour >> 16) & 0xFF) * 32 / 255;
        $g = (($colour >> 8) & 0xFF) * 32 / 255;
        $b = ($colour & 0xFF) * 32 / 255;

        $ri = min(31, (int) $r);
        $gi = min(31, (int) $g);
        $bi = min(31, (int) $b);

        $fr = $r - $ri;
        $fg = $g - $gi;
        $fb = $b - $bi;

        $o = 3267 * $ri + 99 * $gi + 3 * $bi;
        $target = [];

        for ($channel = 0; $channel < 3; $channel++, $o++) {
            $c00 = $table[$o] + ($table[$o + 3] - $table[$o]) * $fb;
            $c01 = $table[$o + 99] + ($table[$o + 102] - $table[$o + 99]) * $fb;
            $c10 = $table[$o + 3267] + ($table[$o + 3270] - $table[$o + 3267]) * $fb;
            $c11 = $table[$o + 3366] + ($table[$o + 3369] - $table[$o + 3366]) * $fb;

            $c0 = $c00 + ($c01 - $c00) * $fg;
            $c1 = $c10 + ($c11 - $c10) * $fg;

            $target[$channel] = $c0 + ($c1 - $c0) * $fr;
        }

        return $target;
    }
}
