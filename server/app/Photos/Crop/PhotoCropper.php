<?php

namespace App\Photos\Crop;

use App\Photos\Faces\Face;

/*
 * The crop rule (docs/ARCHITECTURE.md section 9): the largest window of the photo area's shape
 * that fits in the photo, placed so the main faces with room for hair sit above the band.
 */
class PhotoCropper
{
    /** @param ?array<int, Face> $faces null when the photo was not searched yet */
    public function crop(int $photoWidth, int $photoHeight, ?array $faces, int $targetWidth, int $targetHeight, int $bandHeight): PhotoCrop
    {
        [$width, $height] = $this->window($photoWidth, $photoHeight, $targetWidth, $targetHeight);

        $safeHeight = $height * ($targetHeight - $bandHeight) / $targetHeight;

        $tooSmall = $width < $targetWidth / 1.25;

        $counted = array_filter(
            $faces ?? [],
            fn (Face $face) => min($face->width * $photoWidth, $face->height * $photoHeight) >= 0.03 * min($photoWidth, $photoHeight),
        );

        if ($counted === []) {
            return new PhotoCrop(
                x: (int) round(($photoWidth - $width) / 2),
                y: (int) round(($photoHeight - $height) * 0.35),
                width: $width,
                height: $height,
                skipped: $tooSmall,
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

            return new PhotoCrop($x, $y, $width, $height, skipped: true, kept: [$first]);
        }

        $group = $main;

        foreach ($others as $index => $face) {
            $with = $fit($group + [$index => $face], $headroom);

            if ($with === null) {
                continue;
            }

            $group[$index] = $face;
            $place = $with;
        }

        return new PhotoCrop($place[0], $place[1], $width, $height, skipped: $tooSmall, kept: array_keys($group));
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
     * The window position that holds every face of the group above the band, with 40% of the
     * free height above the faces, or null.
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

    /**
     * The face box in pixels, with room for hair above and the chin below when `$headroom`.
     *
     * @return array{0: float, 1: float, 2: float, 3: float} left, top, right, bottom
     */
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
