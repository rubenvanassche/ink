<?php

namespace App\Photos;

class AlbumListing
{
    /**
     * @param  array<int, AlbumPhoto>  $photos
     * @param  int  $skippedVideos  videos in the album, which the frame cannot show
     * @param  int  $skippedUnreadable  photos without a JPEG the server can read
     */
    public function __construct(
        public string $name,
        public array $photos,
        public int $skippedVideos = 0,
        public int $skippedUnreadable = 0,
    ) {}
}
