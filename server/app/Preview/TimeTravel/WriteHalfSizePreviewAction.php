<?php

namespace App\Preview\TimeTravel;

use App\Frame\Inks\Colour;
use RuntimeException;

/*
 * A picture at half size, every block of 2 by 2 pixels averaged in linear light, for the scaled
 * frame of the time travel page on a screen of one pixel per point. A browser that scales a
 * dithered picture itself averages in gamma space and picks its own samples, so the dots turn
 * darker and shimmer; on a screen of two pixels per point the page shows the full picture.
 */
class WriteHalfSizePreviewAction
{
    public function execute(string $from, string $to): void
    {
        $source = imagecreatefrompng($from);

        if ($source === false) {
            throw new RuntimeException("Could not read PNG `{$from}`.");
        }

        imagepalettetotruecolor($source);

        $linear = array_map(fn (int $value) => Colour::srgbToLinear($value), range(0, 255));

        $width = intdiv(imagesx($source), 2);
        $height = intdiv(imagesy($source), 2);

        $half = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $sums = [0.0, 0.0, 0.0];

                foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$dx, $dy]) {
                    $pixel = imagecolorat($source, 2 * $x + $dx, 2 * $y + $dy);

                    $sums[0] += $linear[($pixel >> 16) & 0xFF];
                    $sums[1] += $linear[($pixel >> 8) & 0xFF];
                    $sums[2] += $linear[$pixel & 0xFF];
                }

                imagesetpixel($half, $x, $y, (Colour::linearToSrgb($sums[0] / 4) << 16) | (Colour::linearToSrgb($sums[1] / 4) << 8) | Colour::linearToSrgb($sums[2] / 4));
            }
        }

        if (! imagepng($half, $to)) {
            throw new RuntimeException("Could not write PNG `{$to}`.");
        }
    }
}
