<?php

namespace App\Photos\Actions;

use App\Frame\Actions\DitherPhotoWithCacheAction;
use App\Frame\Actions\WriteInkPreviewAction;
use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\RenderedFrame;
use App\Photos\Crop\FramePhotoCrops;
use App\Photos\Crop\PhotoCrop;
use App\Photos\FramePhoto;

/*
 * The crop of a photo as it goes to the frame, dithered at the nominal photo area of 1200 by
 * 690 pixels, for the photo page. The picture is named after the dither cache key, so a new
 * crop, new faces or new dither settings give a new picture and an unchanged one is reused.
 */
class RenderPhotoCropAction
{
    public function __construct(
        protected DitherPhotoWithCacheAction $ditherPhoto,
        protected WriteInkPreviewAction $writeInkPreview,
        protected FramePhotoCrops $photoCrops,
    ) {}

    public function execute(FramePhoto $photo, PhotoCrop $crop): RenderedFrame
    {
        $faces = $this->photoCrops->keptFaces($photo->name, $crop);

        $key = $this->ditherPhoto->key($photo->path(), 1200, 690, $crop->rectangle(), $faces);

        $rendered = new RenderedFrame("photo-crops/{$key}");

        if ($rendered->has('ink-adapted.png')) {
            return $rendered;
        }

        $rendered->prepare();

        $dithered = $this->ditherPhoto->execute($photo->path(), 1200, 690, $crop->rectangle(), $faces);

        $this->writeInkPreview->execute($dithered, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());

        return $rendered;
    }
}
