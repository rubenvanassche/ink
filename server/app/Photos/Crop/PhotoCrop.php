<?php

namespace App\Photos\Crop;

/*
 * The part of a photo that goes to the photo area of the frame, in pixels of the photo. A
 * skipped photo still has a crop (the best the rule could do), so a render never fails on it.
 */
class PhotoCrop
{
    /**
     * @param  array<int, int>  $kept  the faces (by their position in the list) inside the crop
     * @param  array<int, int>  $dropped  the faces that did not fit
     * @param  array<int, int>  $ignored  the faces too small to count
     */
    public function __construct(
        public int $x,
        public int $y,
        public int $width,
        public int $height,
        public ?SkipReason $skipReason = null,
        public array $kept = [],
        public array $dropped = [],
        public array $ignored = [],
        public bool $withFaces = false,
    ) {}

    public function skipped(): bool
    {
        return $this->skipReason !== null;
    }

    /** @return array{x: int, y: int, width: int, height: int} */
    public function rectangle(): array
    {
        return ['x' => $this->x, 'y' => $this->y, 'width' => $this->width, 'height' => $this->height];
    }
}
