<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkMap;

class ComposeFrameAction
{
    public function execute(InkMap $interface, InkMap $photo): InkMap
    {
        $width = $interface->width;
        $overlap = min($width, $photo->width);
        $rows = [];

        for ($y = 0; $y < $interface->height; $y++) {
            $row = substr($interface->pixels, $y * $width, $width);

            if ($y < $photo->height) {
                $row = $this->showPhotoThroughTransparentPixels(
                    $row,
                    substr($photo->pixels, $y * $photo->width, $overlap),
                );
            }

            $rows[] = $row;
        }

        $pixels = str_replace("\xFF", "\x00", implode('', $rows));

        return new InkMap($width, $interface->height, $pixels);
    }

    private function showPhotoThroughTransparentPixels(string $interfaceRow, string $photoRow): string
    {
        $interfacePart = substr($interfaceRow, 0, strlen($photoRow));
        $transparentMask = strtr($interfacePart, "\x00\x01\x02\x03\x04\x05", "\x00\x00\x00\x00\x00\x00");

        $composed = ($interfacePart & ~$transparentMask) | ($photoRow & $transparentMask);

        return $composed.substr($interfaceRow, strlen($photoRow));
    }
}
