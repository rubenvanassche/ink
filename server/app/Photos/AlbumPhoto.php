<?php

namespace App\Photos;

use Carbon\CarbonImmutable;

/*
 * One photo of a listing: what the sync stores about it and the rendition to download.
 */
class AlbumPhoto
{
    /**
     * @param  string  $id  the stable identifier of the photo in its album
     * @param  string  $fingerprint  the checksum of the original file, equal across albums
     * @param  string  $rendition  `original`, `jpeg-full` or `jpeg-medium`
     * @param  string  $checksum  the checksum of the rendition
     * @param  string  $url  where to download the rendition; it expires after about 15 minutes
     */
    public function __construct(
        public string $id,
        public string $fingerprint,
        public string $rendition,
        public string $checksum,
        public string $url,
        public int $bytes,
        public int $width,
        public int $height,
        public ?CarbonImmutable $takenAt = null,
    ) {}
}
