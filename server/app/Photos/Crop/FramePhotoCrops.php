<?php

namespace App\Photos\Crop;

use App\Models\PhotoFaces;
use App\Photos\Faces\Face;
use App\Photos\FramePhoto;
use Illuminate\Database\QueryException;

/*
 * The crop of a frame photo, from its size and its stored faces. A photo whose faces were not
 * searched yet (or whose file changed since) is cropped without faces. Reading the faces never
 * fails a render: a database without the table counts as no faces.
 *
 * The photo area of the frame is about 1200 by 690 pixels; its height follows the band and
 * the calendar (684 to 705 pixels in the stored renders). The band covers its bottom 106
 * pixels. The choice and the photo page judge a photo at 1200 by 690, a render crops at the
 * height it measured.
 */
class FramePhotoCrops
{
    public function __construct(protected PhotoCropper $cropper) {}

    public function forPhoto(string $name, int $width = 1200, int $height = 690): PhotoCrop
    {
        $size = @getimagesize(FramePhoto::pathOf($name)) ?: [$width, $height];

        return $this->cropper->crop($size[0], $size[1], $this->faces($name), $width, $height, 106);
    }

    /*
     * The crop for the screen theme, as the position and size of the photo inside the photo
     * area. The area is about the shape of the nominal crop, so the photo is stretched by at
     * most a few percent.
     */
    public function style(string $name): string
    {
        $size = @getimagesize(FramePhoto::pathOf($name));

        if ($size === false) {
            return '';
        }

        $crop = $this->forPhoto($name);

        $percent = fn (float $value) => round($value * 100, 3).'%';

        return implode('; ', [
            'object-fit: fill',
            "left: {$percent(-$crop->x / $crop->width)}",
            "top: {$percent(-$crop->y / $crop->height)}",
            "width: {$percent($size[0] / $crop->width)}",
            "height: {$percent($size[1] / $crop->height)}",
        ]);
    }

    /** @param ?array<int, Face> $faces */
    public function forSize(int $photoWidth, int $photoHeight, ?array $faces, int $width = 1200, int $height = 690): PhotoCrop
    {
        return $this->cropper->crop($photoWidth, $photoHeight, $faces, $width, $height, 106);
    }

    /**
     * The faces a crop of the photo kept, for the dithering.
     *
     * @return array<int, Face>
     */
    public function keptFaces(string $name, PhotoCrop $crop): array
    {
        $faces = $this->faces($name) ?? [];

        return array_values(array_filter(array_map(fn (int $index) => $faces[$index] ?? null, $crop->kept)));
    }

    /** @return ?array<int, Face> null when the photo has no faces of its current file */
    public function faces(string $name): ?array
    {
        $stored = $this->stored($name);

        if ($stored === null) {
            return null;
        }

        if ($stored->file_signature !== FramePhoto::signatureOf($name)) {
            return null;
        }

        return $stored->faceList();
    }

    public function stored(string $name): ?PhotoFaces
    {
        try {
            return PhotoFaces::query()->where('photo', $name)->first();
        } catch (QueryException) {
            return null;
        }
    }
}
