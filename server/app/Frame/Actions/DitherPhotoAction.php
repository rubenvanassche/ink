<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Colour;
use App\Frame\Inks\InkGamut;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use App\Frame\Inks\OpposedInkRule;
use GdImage;
use RuntimeException;

class DitherPhotoAction
{
    /** @param ?array{x: int, y: int, width: int, height: int} $crop the part of the photo to show, a centred cover crop when null */
    public function execute(string $photoPath, int $width, int $height, ?array $crop = null): InkMap
    {
        $image = $this->coverCrop($this->read($photoPath), $width, $height, $crop);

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

    /** @param ?array{x: int, y: int, width: int, height: int} $crop */
    private function coverCrop(GdImage $source, int $width, int $height, ?array $crop): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = max($width / $sourceWidth, $height / $sourceHeight);

        $cropWidth = min($sourceWidth, (int) round($width / $scale));
        $cropHeight = min($sourceHeight, (int) round($height / $scale));
        $cropX = intdiv($sourceWidth - $cropWidth, 2);
        $cropY = intdiv($sourceHeight - $cropHeight, 2);

        if ($crop !== null) {
            $cropWidth = max(1, min($sourceWidth, $crop['width']));
            $cropHeight = max(1, min($sourceHeight, $crop['height']));
            $cropX = max(0, min($sourceWidth - $cropWidth, $crop['x']));
            $cropY = max(0, min($sourceHeight - $cropHeight, $crop['y']));
        }

        $cropped = imagecreatetruecolor($width, $height);

        imagecopyresampled(
            $cropped,
            $source,
            0,
            0,
            $cropX,
            $cropY,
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
     * a colour the inks can mix (see target()), so the average of the dots matches it. Each
     * pixel picks the nearest ink among the inks the target may use (see OpposedInkRule).
     *
     * The target plus the carried error is kept within the range of the inks. That loses some
     * error, so a flat dark green comes out as plain green ink instead of green with a share
     * of black and yellow dots, but letting the error run further puts the rare black dots
     * in rows (worms) across smooth green backgrounds, which looks much worse.
     */
    private function diffuse(GdImage $image, InkPalette $palette): string
    {
        $width = imagesx($image);
        $height = imagesy($image);

        $inks = $palette->adaptedToWhite();
        $linear = $inks->linear;
        $chromaWeight = (float) config('inks.dither.chroma_weight');
        [$table, $inkSetOfPoint, $inkSets] = $this->targetTable(new InkGamut($inks));

        $lowest = [];
        $highest = [];

        foreach ([0, 1, 2] as $channel) {
            $lowest[$channel] = min(array_column($linear, $channel));
            $highest[$channel] = max(array_column($linear, $channel));
        }

        $pixels = str_repeat("\x00", $width * $height);
        $emptyRow = array_fill(0, 3 * ($width + 4), 0.0);
        $errorRows = [$emptyRow, $emptyRow, $emptyRow];

        for ($y = 0; $y < $height; $y++) {
            $step = $y % 2 === 0 ? 1 : -1;
            $x = $step === 1 ? 0 : $width - 1;

            for ($i = 0; $i < $width; $i++, $x += $step) {
                [$red, $green, $blue, $point] = $this->lookUp($table, imagecolorat($image, $x, $y));
                $e = 3 * ($x + 2);

                $wanted = [
                    max($lowest[0], min($highest[0], $red + $errorRows[0][$e])),
                    max($lowest[1], min($highest[1], $green + $errorRows[0][$e + 1])),
                    max($lowest[2], min($highest[2], $blue + $errorRows[0][$e + 2])),
                ];

                [$lightness, $a, $b] = Colour::linearToOklab(...$wanted);

                $ink = 0;
                $nearestDistance = INF;

                foreach ($inkSets[$inkSetOfPoint[$point]] as [$index, $inkLightness, $inkA, $inkB]) {
                    $distance = ($lightness - $inkLightness) ** 2 + $chromaWeight * (($a - $inkA) ** 2 + ($b - $inkB) ** 2);

                    if ($distance < $nearestDistance) {
                        $ink = $index;
                        $nearestDistance = $distance;
                    }
                }

                $pixels[$y * $width + $x] = chr($ink);

                $error = [
                    $wanted[0] - $linear[$ink][0],
                    $wanted[1] - $linear[$ink][1],
                    $wanted[2] - $linear[$ink][2],
                ];

                /*
                 * The Stucki kernel written out, which is faster than a loop over its weights.
                 * The error rows have two spare columns on both sides, so the error that falls
                 * off the photo lands there and is never read.
                 */
                $next = $e + 3 * $step;
                $afterNext = $e + 6 * $step;
                $previous = $e - 3 * $step;
                $beforePrevious = $e - 6 * $step;

                foreach ([0, 1, 2] as $channel) {
                    $value = $error[$channel];

                    $errorRows[0][$next + $channel] += $value * (8 / 42);
                    $errorRows[0][$afterNext + $channel] += $value * (4 / 42);

                    $errorRows[1][$beforePrevious + $channel] += $value * (2 / 42);
                    $errorRows[1][$previous + $channel] += $value * (4 / 42);
                    $errorRows[1][$e + $channel] += $value * (8 / 42);
                    $errorRows[1][$next + $channel] += $value * (4 / 42);
                    $errorRows[1][$afterNext + $channel] += $value * (2 / 42);

                    $errorRows[2][$beforePrevious + $channel] += $value * (1 / 42);
                    $errorRows[2][$previous + $channel] += $value * (2 / 42);
                    $errorRows[2][$e + $channel] += $value * (4 / 42);
                    $errorRows[2][$next + $channel] += $value * (2 / 42);
                    $errorRows[2][$afterNext + $channel] += $value * (1 / 42);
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
     * interpolated targets can still be mixed from the inks. Every grid point also gets the
     * inks its target may use; a pixel takes those of the nearest grid point.
     *
     * @return array{
     *     0: array<int, float>,
     *     1: array<int, int>,
     *     2: array<int, array<int, array{0: int, 1: float, 2: float, 3: float}>>
     * } three linear channels per grid point, the ink set per grid point, and per ink set the
     *   index and Oklab colour of each ink
     */
    private function targetTable(InkGamut $gamut): array
    {
        $contrast = (float) config('inks.dither.contrast');
        $saturation = (float) config('inks.dither.saturation');
        $midtoneLift = (float) config('inks.dither.midtone_lift');
        $liftFullBelow = (float) config('inks.dither.lift_full_below_cusp_share');
        $liftNoneAbove = (float) config('inks.dither.lift_none_above_cusp_share');
        $rule = new OpposedInkRule(
            $gamut,
            (float) config('inks.dither.opposite_hue_angle'),
            (float) config('inks.dither.opposed_ink_minimum_chroma'),
        );

        $table = [];
        $inkSetOfPoint = [];
        $inkSets = [];
        $inkSetIds = [];

        for ($r = 0; $r <= 32; $r++) {
            for ($g = 0; $g <= 32; $g++) {
                for ($b = 0; $b <= 32; $b++) {
                    $target = $this->target(
                        $gamut,
                        [$r * 255 / 32, $g * 255 / 32, $b * 255 / 32],
                        $contrast,
                        $saturation,
                        $midtoneLift,
                        $liftFullBelow,
                        $liftNoneAbove,
                    );

                    array_push($table, ...$target);

                    $indices = $rule->inksFor($target);
                    $key = implode(',', $indices);

                    if (! isset($inkSetIds[$key])) {
                        $inkSetIds[$key] = count($inkSets);
                        $inkSets[] = array_map(fn (int $index) => [$index, ...$gamut->inks->oklab[$index]], $indices);
                    }

                    $inkSetOfPoint[] = $inkSetIds[$key];
                }
            }
        }

        return [$table, $inkSetOfPoint, $inkSets];
    }

    /**
     * The panel colour a photo colour should become. Lightness goes through a gentle S curve
     * (more contrast in the middle, soft roll off at both ends instead of clipping) and a lift
     * of the mid tones, and is mapped onto the panel's own grey between the black and the white ink. The
     * colour (Oklab a and b) gets the saturation boost and is added on top, then the gamut
     * takes away chroma (and some lightness) at constant hue until the inks can mix it.
     *
     * The lift brings skin up to where white, red and yellow ink can mix it without dark
     * dots. It adds `$midtoneLift` at lightness 2/3 and less towards both ends, so shadows
     * keep their depth. A colour that already uses most of the chroma the inks reach at its
     * hue (a saturated red, a meadow green) is not lifted: a lighter version of it would only
     * be paler.
     *
     * @param  array{0: float, 1: float, 2: float}  $srgb  0 to 255
     * @return array{0: float, 1: float, 2: float} linear RGB relative to the white ink
     */
    private function target(
        InkGamut $gamut,
        array $srgb,
        float $contrast,
        float $saturation,
        float $midtoneLift,
        float $liftFullBelow,
        float $liftNoneAbove,
    ): array {
        [$lightness, $a, $b] = Colour::linearToOklab(...array_map(
            fn (float $channel) => Colour::srgbToLinear((int) round($channel)),
            $srgb,
        ));

        $a *= $saturation;
        $b *= $saturation;

        $curve = 2 * ($contrast - 1);
        $lightness = max(0.0, min(1.0, $lightness));
        $lightness = (1 - $curve) * $lightness + $curve * $lightness * $lightness * (3 - 2 * $lightness);

        $cuspShare = hypot($a, $b) / $gamut->cuspAt(atan2($b, $a))[1];
        $liftShare = max(0.0, min(1.0, ($liftNoneAbove - $cuspShare) / ($liftNoneAbove - $liftFullBelow)));
        $lightness += $liftShare * $midtoneLift * 27 / 4 * $lightness * $lightness * (1 - $lightness);

        return $gamut->fit($lightness ** 3, $a, $b);
    }

    /**
     * @param  array<int, float>  $table
     * @return array{0: float, 1: float, 2: float, 3: int} the interpolated target and the nearest grid point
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

        $target[] = 1089 * ($ri + (int) round($fr)) + 33 * ($gi + (int) round($fg)) + $bi + (int) round($fb);

        return $target;
    }
}
