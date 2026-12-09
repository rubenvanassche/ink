<?php

namespace App\Photos\Crop;

use App\Photos\Faces\Face;

/*
 * The crop rule and the portrait rule (docs/ARCHITECTURE.md, section 9).
 *
 * The crop is always the largest window of the photo area's shape that fits in the photo:
 * the full width of a portrait photo, the full height of a wide one. The photos are already
 * barely larger than the area (1536 pixels wide for 1200), so zooming in would mean
 * upscaling; the rule only chooses where the window sits.
 *
 * - Faces smaller than 3% of the photo's short side are ignored (people far away, and nearly
 *   all false hits of the detector).
 * - The main faces are those of at least 40% of the area of the largest face. Each gets a
 *   head box: the face box plus room for hair above and the chin below. The window holds
 *   every head box above the band, with 40% of the free height above the faces and 60%
 *   below them, so a face sits in the upper half and the band never covers it.
 * - When the head boxes do not fit, the bare face boxes are tried (less headroom). When the
 *   main faces still do not fit, the photo is skipped: two people far apart in a portrait
 *   photo, or one face larger than the area.
 * - Smaller faces join when they still fit; the others are left out of the crop.
 * - Without faces the window is centred and sits a little above the middle.
 * - A photo whose window is narrower than the area divided by 1.25 is skipped as too small.
 */
class PhotoCropper
{
    /** @param ?array<int, Face> $faces null when the photo was not searched yet */
    public function crop(int $photoWidth, int $photoHeight, ?array $faces, int $targetWidth, int $targetHeight, int $bandHeight): PhotoCrop
    {
        [$width, $height] = $this->window($photoWidth, $photoHeight, $targetWidth, $targetHeight);

        $safeHeight = $height * ($targetHeight - $bandHeight) / $targetHeight;

        $ignored = [];
        $counted = [];

        foreach ($faces ?? [] as $index => $face) {
            if (min($face->width * $photoWidth, $face->height * $photoHeight) < 0.03 * min($photoWidth, $photoHeight)) {
                $ignored[] = $index;

                continue;
            }

            $counted[$index] = $face;
        }

        $tooSmall = $width < $targetWidth / 1.25;

        if ($counted === []) {
            return new PhotoCrop(
                x: (int) round(($photoWidth - $width) / 2),
                y: (int) round(($photoHeight - $height) * 0.35),
                width: $width,
                height: $height,
                skipReason: $tooSmall ? SkipReason::TooSmall : null,
                ignored: $ignored,
            );
        }

        uasort($counted, fn (Face $a, Face $b) => $this->area($b) <=> $this->area($a));

        $largest = $this->area(reset($counted));

        $main = array_filter($counted, fn (Face $face) => $this->area($face) >= 0.4 * $largest);
        $others = array_diff_key($counted, $main);

        $fit = fn (array $group, bool $headroom) => $this->place($group, $headroom, $photoWidth, $photoHeight, $width, $height, $safeHeight);

        $headroom = true;
        $place = $fit($main, true);

        if ($place === null) {
            $headroom = false;
            $place = $fit($main, false);
        }

        if ($place === null) {
            $first = array_key_first($counted);

            [$x, $y] = $fit([$first => $counted[$first]], false) ?? $this->around($counted[$first], $photoWidth, $photoHeight, $width, $height, $safeHeight);

            return new PhotoCrop(
                x: $x,
                y: $y,
                width: $width,
                height: $height,
                skipReason: $tooSmall ? SkipReason::TooSmall : (count($main) > 1 ? SkipReason::FacesTooFarApart : SkipReason::FaceTooLarge),
                kept: [$first],
                dropped: array_values(array_diff(array_keys($counted), [$first])),
                ignored: $ignored,
                withFaces: true,
            );
        }

        $group = $main;
        $dropped = [];

        foreach ($others as $index => $face) {
            $with = $fit($group + [$index => $face], $headroom);

            if ($with === null) {
                $dropped[] = $index;

                continue;
            }

            $group[$index] = $face;
            $place = $with;
        }

        return new PhotoCrop(
            x: $place[0],
            y: $place[1],
            width: $width,
            height: $height,
            skipReason: $tooSmall ? SkipReason::TooSmall : null,
            kept: array_keys($group),
            dropped: $dropped,
            ignored: $ignored,
            withFaces: true,
        );
    }

    /** @return array{0: int, 1: int} the largest window of the target's shape inside the photo */
    private function window(int $photoWidth, int $photoHeight, int $targetWidth, int $targetHeight): array
    {
        if ($photoWidth * $targetHeight > $photoHeight * $targetWidth) {
            return [(int) round($photoHeight * $targetWidth / $targetHeight), $photoHeight];
        }

        return [$photoWidth, (int) round($photoWidth * $targetHeight / $targetWidth)];
    }

    /**
     * The window position that holds every face of the group above the band, or null.
     *
     * @param  array<int, Face>  $group
     * @return ?array{0: int, 1: int}
     */
    private function place(array $group, bool $headroom, int $photoWidth, int $photoHeight, int $width, int $height, float $safeHeight): ?array
    {
        $boxes = array_map(fn (Face $face) => $this->box($face, $headroom, $photoWidth, $photoHeight), $group);

        $left = min(array_column($boxes, 0));
        $top = min(array_column($boxes, 1));
        $right = max(array_column($boxes, 2));
        $bottom = max(array_column($boxes, 3));

        if ($right - $left > $width) {
            return null;
        }

        if ($bottom - $top > $safeHeight) {
            return null;
        }

        $x = $this->clamp(($left + $right - $width) / 2, $photoWidth - $width);
        $y = $this->clamp($top - ($safeHeight - ($bottom - $top)) * 0.4, $photoHeight - $height);

        if ($top < $y - 0.5) {
            return null;
        }

        if ($bottom > $y + $safeHeight + 0.5) {
            return null;
        }

        return [$x, $y];
    }

    /** @return array{0: int, 1: int} a window around the centre of one face, for a skipped photo */
    private function around(Face $face, int $photoWidth, int $photoHeight, int $width, int $height, float $safeHeight): array
    {
        return [
            $this->clamp(($face->x + $face->width / 2) * $photoWidth - $width / 2, $photoWidth - $width),
            $this->clamp(($face->y + $face->height / 2) * $photoHeight - $safeHeight / 2, $photoHeight - $height),
        ];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} left, top, right, bottom in pixels, inside the photo */
    private function box(Face $face, bool $headroom, int $photoWidth, int $photoHeight): array
    {
        $left = $face->x * $photoWidth;
        $top = $face->y * $photoHeight;
        $right = ($face->x + $face->width) * $photoWidth;
        $bottom = ($face->y + $face->height) * $photoHeight;

        if ($headroom) {
            $faceWidth = $right - $left;
            $faceHeight = $bottom - $top;

            $left -= 0.2 * $faceWidth;
            $right += 0.2 * $faceWidth;
            $top -= 0.6 * $faceHeight;
            $bottom += 0.25 * $faceHeight;
        }

        return [max(0, $left), max(0, $top), min($photoWidth, $right), min($photoHeight, $bottom)];
    }

    private function clamp(float $value, int $maximum): int
    {
        return (int) round(max(0, min($maximum, $value)));
    }

    private function area(Face $face): float
    {
        return $face->width * $face->height;
    }
}
