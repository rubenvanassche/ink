<?php

namespace App\Photos\Actions;

use App\Models\PhotoAlbum;
use App\Photos\AlbumLink;
use App\Photos\AlbumStatus;

/*
 * Every album of `photos.albums` with its stored photos and the state of its last sync, in the
 * order of config.yaml. An album that never synced shows without numbers.
 */
class GatherPhotosStatusAction
{
    /** @return array<int, AlbumStatus> */
    public function execute(): array
    {
        $stored = PhotoAlbum::query()->withCount('photos')->get()->keyBy('key');

        return collect(AlbumLink::configured())
            ->values()
            ->map(function (string $link, int $index) use ($stored) {
                $album = $stored->get(AlbumLink::key($link));

                return new AlbumStatus(
                    position: $index + 1,
                    name: $album?->name,
                    photos: $album?->photos_count ?? 0,
                    skippedVideos: $album?->skipped_videos ?? 0,
                    skippedUnreadable: $album?->skipped_unreadable ?? 0,
                    syncedAt: $album?->synced_at,
                    changedAt: $album?->changed_at,
                    failedAt: $album?->failed_at,
                    error: $album?->error,
                );
            })
            ->all();
    }

    /** The photos of albums that left config.yaml and wait for the cleanup of the next sync. */
    public function waitingForCleanup(): int
    {
        $keys = array_map(fn (string $link) => AlbumLink::key($link), AlbumLink::configured());

        return PhotoAlbum::query()->whereNotIn('key', $keys)->withCount('photos')->get()->sum('photos_count');
    }
}
