<?php

namespace App\Frame\Actions;

use App\Frame\Inks\Colour;
use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use RuntimeException;

/*
 * A smaller picture of a frame, every block of `factor` by `factor` pixels averaged in linear
 * light. That is roughly what the eye sees from a distance; a browser that scales the full
 * picture averages in gamma space, which makes patterns and dithered areas look too dark.
 */
class WriteReducedInkPreviewAction
{
    public function execute(InkMap $inkMap, string $pngPath, int $factor, ?InkPalette $palette = null): void
    {
        $linear = ($palette ?? InkPalette::measured())->linear;

        $width = intdiv($inkMap->width, $factor);
        $height = intdiv($inkMap->height, $factor);
        $count = $factor * $factor;

        $image = imagecreatetruecolor($width, $height);

        for ($blockY = 0; $blockY < $height; $blockY++) {
            $sums = array_fill(0, $width * 3, 0.0);

            for ($y = $blockY * $factor; $y < ($blockY + 1) * $factor; $y++) {
                $offset = $y * $inkMap->width;

                for ($x = 0; $x < $width * $factor; $x++) {
                    $ink = $linear[ord($inkMap->pixels[$offset + $x])] ?? $linear[0];
                    $slot = intdiv($x, $factor) * 3;

                    $sums[$slot] += $ink[0];
                    $sums[$slot + 1] += $ink[1];
                    $sums[$slot + 2] += $ink[2];
                }
            }

            for ($blockX = 0; $blockX < $width; $blockX++) {
                $colour = imagecolorallocate(
                    $image,
                    Colour::linearToSrgb($sums[$blockX * 3] / $count),
                    Colour::linearToSrgb($sums[$blockX * 3 + 1] / $count),
                    Colour::linearToSrgb($sums[$blockX * 3 + 2] / $count),
                );

                imagesetpixel($image, $blockX, $blockY, $colour);
            }
        }

        if (! imagepng($image, $pngPath)) {
            throw new RuntimeException("Could not write PNG `{$pngPath}`.");
        }
    }
}
