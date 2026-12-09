<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Colour;
use App\Frame\Inks\InkGamut;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use App\Frame\Inks\OpposedInkRule;
use App\Frame\Inks\WhiteBalance;
use App\Photos\Faces\Face;
use GdImage;
use RuntimeException;

class DitherPhotoAction
{
    /**
     * @param  ?array{x: int, y: int, width: int, height: int}  $crop  the part of the photo to show, a centred cover crop when null
     * @param  array<int, Face>  $faces  the faces the crop kept, relative to the whole photo
     * @param  ?string  $tuning  `plain` for `inks.dither` alone, a photo tuning of `inks.dither_tunings`, or null for the default of the ink option `photo_tuning`
     */
    public function execute(string $photoPath, int $width, int $height, ?array $crop = null, array $faces = [], ?string $tuning = null): InkMap
    {
        $settings = self::settings($tuning);
        $source = $this->read($photoPath);
        $rectangle = $this->cropRectangle($source, $width, $height, $crop);
        $image = $this->resize($source, $rectangle, $width, $height);
        $faceBoxes = $this->faceBoxes($faces, imagesx($source), imagesy($source), $rectangle, $width, $height);

        return new InkMap($width, $height, $this->diffuse(
            $image,
            InkPalette::measured(),
            $settings,
            WhiteBalance::measure($image, $faceBoxes, $settings),
        ));
    }

    /**
     * The dither settings of a photo tuning: `inks.dither` with the values the tuning changes.
     * Without a tuning the default of the ink option `photo_tuning` applies, so every caller
     * follows that default.
     *
     * @return array<string, mixed>
     */
    public static function settings(?string $tuning = null): array
    {
        $tuning ??= config('frame.ink_theme.options.photo_tuning.default');
        $settings = config('inks.dither');

        if ($tuning === 'plain') {
            return $settings;
        }

        return [...$settings, ...config("inks.dither_tunings.{$tuning}", [])];
    }

    /** @return array<int, string> the names of the photo tunings, `plain` first */
    public static function tunings(): array
    {
        return ['plain', ...array_keys(config('inks.dither_tunings', []))];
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

    /**
     * @param  ?array{x: int, y: int, width: int, height: int}  $crop
     * @return array{0: int, 1: int, 2: int, 3: int} left, top, width and height in pixels of the photo
     */
    private function cropRectangle(GdImage $source, int $width, int $height, ?array $crop): array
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

        return [$cropX, $cropY, $cropWidth, $cropHeight];
    }

    /** @param array{0: int, 1: int, 2: int, 3: int} $rectangle */
    private function resize(GdImage $source, array $rectangle, int $width, int $height): GdImage
    {
        [$cropX, $cropY, $cropWidth, $cropHeight] = $rectangle;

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

    /**
     * @param  array<int, Face>  $faces
     * @param  array{0: int, 1: int, 2: int, 3: int}  $rectangle
     * @return array<int, array{0: int, 1: int, 2: int, 3: int}> left, top, right and bottom in pixels of the dithered picture
     */
    private function faceBoxes(array $faces, int $sourceWidth, int $sourceHeight, array $rectangle, int $width, int $height): array
    {
        [$cropX, $cropY, $cropWidth, $cropHeight] = $rectangle;

        $scaleX = $width / $cropWidth;
        $scaleY = $height / $cropHeight;

        $boxes = array_map(fn (Face $face) => [
            max(0, (int) round(($face->x * $sourceWidth - $cropX) * $scaleX)),
            max(0, (int) round(($face->y * $sourceHeight - $cropY) * $scaleY)),
            min($width, (int) round((($face->x + $face->width) * $sourceWidth - $cropX) * $scaleX)),
            min($height, (int) round((($face->y + $face->height) * $sourceHeight - $cropY) * $scaleY)),
        ], $faces);

        return array_values(array_filter($boxes, fn (array $box) => $box[2] - $box[0] >= 4 && $box[3] - $box[1] >= 4));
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
     *
     * Two options of a photo tuning act here. `sharpen` adds that share of the difference
     * between the photo and a blurred copy (an unsharp mask on the sRGB values), so edges of
     * a few pixels survive the dots. `error_kept` below 1 passes on only that share of the
     * error (as Atkinson dithering does), so a lone dot of another ink in a dark or light area
     * that only carried error would have asked for does not appear. `full_error_between` keeps
     * the full error for wanted colours between two Oklab lightness values (skin, mid tones),
     * where losing error shifts the colour.
     *
     * @param  array<string, mixed>  $settings
     */
    private function diffuse(GdImage $image, InkPalette $palette, array $settings, WhiteBalance $whiteBalance): string
    {
        $width = imagesx($image);
        $height = imagesy($image);

        $inks = $palette->adaptedToWhite();
        $linear = $inks->linear;
        $chromaWeight = (float) $settings['chroma_weight'];
        $errorKept = (float) ($settings['error_kept'] ?? 1.0);
        [$fullErrorFrom, $fullErrorTo] = $settings['full_error_between'] ?? [0.0, 1.0];
        $sharpen = (float) ($settings['sharpen'] ?? 0.0);
        $blurred = $sharpen > 0.0 ? $this->blurred($image, (int) $settings['sharpen_blur_passes']) : null;
        [$table, $inkSetOfPoint, $inkSets] = $this->targetTable(new InkGamut($inks), $settings, $whiteBalance);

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
                $colour = imagecolorat($image, $x, $y);

                if ($blurred !== null) {
                    $colour = $this->sharpened($colour, imagecolorat($blurred, $x, $y), $sharpen);
                }

                [$red, $green, $blue, $point] = $this->lookUp($table, $colour);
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

                $kept = $errorKept === 1.0 ? 1.0 : $this->errorShare($lightness, $errorKept, $fullErrorFrom, $fullErrorTo);

                $error = [
                    ($wanted[0] - $linear[$ink][0]) * $kept,
                    ($wanted[1] - $linear[$ink][1]) * $kept,
                    ($wanted[2] - $linear[$ink][2]) * $kept,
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

    /*
     * The share of the error passed on: all of it for a wanted lightness between the two
     * values of `full_error_between`, `error_kept` from 0.1 below or above them.
     */
    private function errorShare(float $lightness, float $errorKept, float $from, float $to): float
    {
        $distance = max($from - $lightness, $lightness - $to, 0.0);

        return $errorKept + (1 - $errorKept) * max(0.0, 1 - $distance / 0.1);
    }

    private function blurred(GdImage $image, int $passes): GdImage
    {
        $copy = imagecreatetruecolor(imagesx($image), imagesy($image));

        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        for ($pass = 0; $pass < $passes; $pass++) {
            imagefilter($copy, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $copy;
    }

    private function sharpened(int $colour, int $blurred, float $amount): int
    {
        $result = 0;

        foreach ([16, 8, 0] as $shift) {
            $value = ($colour >> $shift) & 0xFF;
            $value += $amount * ($value - (($blurred >> $shift) & 0xFF));

            $result |= max(0, min(255, (int) round($value))) << $shift;
        }

        return $result;
    }

    /**
     * The target of every photo colour is computed on a 33 x 33 x 33 grid of sRGB values and
     * interpolated in between. A mix of colours inside the gamut stays inside it, so the
     * interpolated targets can still be mixed from the inks. Every grid point also gets the
     * inks its target may use; a pixel takes those of the nearest grid point.
     *
     *
     * @param  array<string, mixed>  $settings
     * @return array{
     *     0: array<int, float>,
     *     1: array<int, int>,
     *     2: array<int, array<int, array{0: int, 1: float, 2: float, 3: float}>>
     * } three linear channels per grid point, the ink set per grid point, and per ink set the
     *   index and Oklab colour of each ink
     */
    private function targetTable(InkGamut $gamut, array $settings, WhiteBalance $whiteBalance): array
    {
        $rule = new OpposedInkRule(
            $gamut,
            (float) $settings['opposite_hue_angle'],
            (float) $settings['opposed_ink_minimum_chroma'],
        );
        $hueFromGrey = (bool) ($settings['opposed_hue_from_grey'] ?? false);

        $table = [];
        $inkSetOfPoint = [];
        $inkSets = [];
        $inkSetIds = [];

        for ($r = 0; $r <= 32; $r++) {
            for ($g = 0; $g <= 32; $g++) {
                for ($b = 0; $b <= 32; $b++) {
                    [$target, $offset] = $this->target($gamut, [$r * 255 / 32, $g * 255 / 32, $b * 255 / 32], $settings, $whiteBalance);

                    array_push($table, ...$target);

                    $indices = $rule->inksFor($target, $hueFromGrey ? $offset : null);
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
     * dots. It adds `midtone_lift` at lightness 2/3 and less towards both ends, so shadows
     * keep their depth. A colour that already uses most of the chroma the inks reach at its
     * hue (a saturated red, a meadow green) is not lifted: a lighter version of it would only
     * be paler.
     *
     * Options of a photo tuning, all off in the plain settings: the white balance
     * (WhiteBalance) comes first. `shadow_chroma` fades the colour out below a lightness:
     * none of it at its first value, all of it from its second value up, so dark clothes and
     * shadows become black instead of coloured speckle.
     *
     * @param  array{0: float, 1: float, 2: float}  $srgb  0 to 255
     * @param  array<string, mixed>  $settings
     * @return array{0: array{0: float, 1: float, 2: float}, 1: array{0: float, 1: float}} linear RGB relative to the white ink, and the colour offset from the panel grey (Oklab a and b)
     */
    private function target(InkGamut $gamut, array $srgb, array $settings, WhiteBalance $whiteBalance): array
    {
        $linear = array_map(fn (float $channel) => Colour::srgbToLinear((int) round($channel)), $srgb);

        [$lightness, $a, $b] = $whiteBalance->apply($linear);

        if (($settings['shadow_chroma'] ?? null) !== null) {
            [$from, $to] = $settings['shadow_chroma'];
            $share = max(0.0, min(1.0, ($lightness - $from) / ($to - $from)));
            $share = $share * $share * (3 - 2 * $share);

            $a *= $share;
            $b *= $share;
        }

        $a *= (float) $settings['saturation'];
        $b *= (float) $settings['saturation'];

        $curve = 2 * ((float) $settings['contrast'] - 1);
        $lightness = max(0.0, min(1.0, $lightness));
        $lightness = (1 - $curve) * $lightness + $curve * $lightness * $lightness * (3 - 2 * $lightness);

        $liftFullBelow = (float) $settings['lift_full_below_cusp_share'];
        $liftNoneAbove = (float) $settings['lift_none_above_cusp_share'];

        $cuspShare = hypot($a, $b) / $gamut->cuspAt(atan2($b, $a))[1];
        $liftShare = max(0.0, min(1.0, ($liftNoneAbove - $cuspShare) / ($liftNoneAbove - $liftFullBelow)));
        $lightness += $liftShare * (float) $settings['midtone_lift'] * 27 / 4 * $lightness * $lightness * (1 - $lightness);

        return [$gamut->fit($lightness ** 3, $a, $b), [$a, $b]];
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
