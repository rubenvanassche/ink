<?php

namespace App\Photos;

use App\Models\PhotoFaces;
use App\Photos\Crop\PhotoCrop;
use App\Photos\Faces\Face;
use Carbon\CarbonImmutable;

/*
 * What the frame knows about one photo: its faces, its crop at the nominal photo area, the
 * "never show" flag and when a device frame last showed it.
 */
class PhotoReview
{
    /** @param ?array<int, Face> $faces null while the photo was not searched */
    public function __construct(
        public FramePhoto $photo,
        public ?PhotoFaces $stored,
        public ?array $faces,
        public PhotoCrop $crop,
        public ?CarbonImmutable $hiddenAt,
        public ?CarbonImmutable $lastShownAt,
    ) {}

    public function usable(): bool
    {
        if ($this->hiddenAt !== null) {
            return false;
        }

        return ! $this->crop->skipped();
    }

    public function hidden(): bool
    {
        return $this->hiddenAt !== null;
    }
}
