<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkMap;
use App\Frame\Inks\InkPalette;
use RuntimeException;

class WriteInkPreviewAction
{
    public function execute(InkMap $inkMap, string $pngPath, ?InkPalette $palette = null): void
    {
        $image = imagecreate($inkMap->width, $inkMap->height);

        $colours = [];

        foreach (($palette ?? InkPalette::measured())->srgb as $index => [$r, $g, $b]) {
            $colours[$index] = imagecolorallocate($image, $r, $g, $b);
        }

        $colours[255] = imagecolorallocatealpha($image, 0, 0, 0, 127);

        imagecolortransparent($image, $colours[255]);

        $offset = 0;

        for ($y = 0; $y < $inkMap->height; $y++) {
            for ($x = 0; $x < $inkMap->width; $x++, $offset++) {
                imagesetpixel($image, $x, $y, $colours[ord($inkMap->pixels[$offset])]);
            }
        }

        if (! imagepng($image, $pngPath)) {
            throw new RuntimeException("Could not write PNG `{$pngPath}`.");
        }
    }
}
