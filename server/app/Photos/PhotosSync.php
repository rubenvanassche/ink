<?php

namespace App\Photos;

/*
 * The result of `sync-photos`: one AlbumSync per album of config.yaml, and the cleanup of
 * what no album owns any more. `cleanedUp` is false when the cleanup did not run (an album
 * failed, or config.yaml has errors), with the reason in `cleanupSkipped`.
 */
class PhotosSync
{
    /** @param array<int, AlbumSync> $albums */
    public function __construct(
        public array $albums,
        public bool $cleanedUp,
        public ?string $cleanupSkipped = null,
        public int $removedAlbums = 0,
        public int $removedAlbumPhotos = 0,
        public int $strayFiles = 0,
    ) {}

    public function failed(): int
    {
        return collect($this->albums)->filter(fn (AlbumSync $album) => $album->error !== null)->count();
    }
}
