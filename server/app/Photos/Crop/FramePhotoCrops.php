<?php

namespace App\Photos\Crop;

use App\Photos\Faces\Face;
use App\Photos\FramePhoto;
use App\Photos\FramePhotos;

/*
 * The crop of a frame photo from its size and its faces. The photo area is about 1200 by 690
 * pixels (its height follows the band and the calendar) and the band covers its bottom 106
 * pixels. The choice and the photo page judge a photo at 1200 by 690, a render crops at the
 * height it measured.
 */
class FramePhotoCrops
{
    public function __construct(
        protected PhotoCropper $cropper,
        protected FramePhotos $framePhotos,
    ) {}

    public function crop(FramePhoto $photo, int $width = 1200, int $height = 690): PhotoCrop
    {
        return $this->cropper->crop($photo->width, $photo->height, $photo->faces, $width, $height, 106);
    }

    public function forPhoto(string $name, int $width = 1200, int $height = 690): PhotoCrop
    {
        return $this->crop($this->framePhotos->find($name), $width, $height);
    }

    /** @return array<int, Face> the faces a crop of the photo kept, for the dithering */
    public function keptFaces(string $name, PhotoCrop $crop): array
    {
        $faces = $this->framePhotos->find($name)->faces ?? [];

        return array_values(array_filter(array_map(fn (int $index) => $faces[$index] ?? null, $crop->kept)));
    }

    /*
     * The crop for the screen theme, as the position and size of the photo inside the photo
     * area. The area is about the shape of the nominal crop, so the photo is stretched by at
     * most a few percent.
     */
    public function style(string $name): string
    {
        $photo = $this->framePhotos->find($name);

        if (! is_file($photo->path())) {
            return '';
        }

        $crop = $this->crop($photo);

        $percent = fn (float $value) => round($value * 100, 3).'%';

        return implode('; ', [
            'object-fit: fill',
            "left: {$percent(-$crop->x / $crop->width)}",
            "top: {$percent(-$crop->y / $crop->height)}",
            "width: {$percent($photo->width / $crop->width)}",
            "height: {$percent($photo->height / $crop->height)}",
        ]);
    }
}
