<?php

namespace App\Photos;

/*
 * The result of the sync of one album. `listed` is false when the album could not be read:
 * then nothing of it changed.
 */
class AlbumSync
{
    public function __construct(
        public string $key,
        public ?string $name,
        public bool $listed,
        public int $added = 0,
        public int $replaced = 0,
        public int $removed = 0,
        public int $unchanged = 0,
        public int $failedDownloads = 0,
        public int $skippedVideos = 0,
        public int $skippedUnreadable = 0,
        public ?string $error = null,
    ) {}

    public function photos(): int
    {
        return $this->added + $this->replaced + $this->unchanged;
    }
}
