<?php

namespace App\Frame\Actions;

use App\Frame\Inks\InkPalette;
use App\Frame\Rendering\RenderedFrame;

class RenderPhotoSampleAction
{
    public function __construct(
        protected DitherPhotoWithCacheAction $ditherPhoto,
        protected WriteInkPreviewAction $writeInkPreview,
    ) {}

    public function execute(string $photo, int $width = 1200, int $height = 690, bool $fresh = false): RenderedFrame
    {
        $rendered = RenderedFrame::forPhoto($photo, $width, $height);
        $photoTuning = config('frame.ink_theme.options.photo_tuning.default');

        if (! $fresh && $rendered->has('ink.png') && $rendered->matchesPhotoTuning($photoTuning)) {
            return $rendered;
        }

        $rendered->prepare();

        $dithered = $this->ditherPhoto->execute(resource_path("scenarios/photos/{$photo}"), $width, $height, tuning: $photoTuning);

        $this->writeInkPreview->execute($dithered, $rendered->path('ink-adapted.png'), InkPalette::measured()->adaptedToWhite());
        $this->writeInkPreview->execute($dithered, $rendered->path('ink.png'));
        $rendered->writeDetails(['photo_tuning' => $photoTuning]);

        return $rendered;
    }
}
