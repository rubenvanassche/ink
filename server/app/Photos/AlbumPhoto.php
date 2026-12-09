<?php

namespace App\Photos;

use Carbon\CarbonImmutable;

/*
 * One photo of an album listing: its id in the album, the checksum of its original (the same
 * in every album), and the medium JPEG to download, whose link expires after about 15 minutes.
 */
class AlbumPhoto
{
    public function __construct(
        public string $id,
        public string $fingerprint,
        public string $checksum,
        public string $url,
        public int $bytes,
        public ?CarbonImmutable $takenAt = null,
    ) {}
}
