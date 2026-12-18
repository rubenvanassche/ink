<?php

namespace App\Photos\Crop;

/*
 * The part of a photo that goes to the photo area, in pixels of the photo. A skipped photo
 * (its faces do not fit above the band, or it is too small) still has a crop, so a render
 * never fails on it.
 */
class PhotoCrop
{
    /** @param array<int, int> $kept the faces (by their position in the list) inside the crop */
    public function __construct(
        public int $x,
        public int $y,
        public int $width,
        public int $height,
        public bool $skipped = false,
        public array $kept = [],
    ) {}

    /** @return array{x: int, y: int, width: int, height: int} */
    public function rectangle(): array
    {
        return ['x' => $this->x, 'y' => $this->y, 'width' => $this->width, 'height' => $this->height];
    }
}
