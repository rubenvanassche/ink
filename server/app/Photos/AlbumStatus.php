<?php

namespace App\Photos;

use Carbon\CarbonImmutable;

/*
 * The sync state of one album of `photos.albums`, for the preview index. Never the link: the
 * album shows by its name, or by its position before the first sync.
 */
class AlbumStatus
{
    public function __construct(
        public int $position,
        public ?string $name = null,
        public int $photos = 0,
        public int $skippedVideos = 0,
        public int $skippedUnreadable = 0,
        public ?CarbonImmutable $syncedAt = null,
        public ?CarbonImmutable $changedAt = null,
        public ?CarbonImmutable $failedAt = null,
        public ?string $error = null,
    ) {}

    public function label(): string
    {
        return $this->name ?? "Album {$this->position}";
    }

    public function isFailing(): bool
    {
        if ($this->failedAt === null) {
            return false;
        }

        return $this->syncedAt === null || $this->failedAt->greaterThan($this->syncedAt);
    }
}
