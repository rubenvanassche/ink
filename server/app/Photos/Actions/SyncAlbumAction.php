<?php

namespace App\Photos\Actions;

use App\DataDisk\DataDisk;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Photos\AlbumLink;
use App\Photos\AlbumListing;
use App\Photos\AlbumPhoto;
use App\Photos\AlbumSync;
use App\Photos\PhotosException;
use App\Photos\SharedAlbumReader;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/*
 * Mirrors one shared album to `photos/<key>/` on the data disk: downloads the photos that are
 * new or changed (another checksum, after an edit), deletes the photos that left the album,
 * and keeps the rest. A listing that fails, or that holds nothing at all, changes nothing: an
 * empty answer counts as a failure, never as an empty album. A photo whose download fails
 * keeps its earlier copy (if any) and is tried again at the next sync.
 */
class SyncAlbumAction
{
    public function __construct(protected SharedAlbumReader $reader) {}

    /** @param ?Closure(string): void $report receives a line before each photo is downloaded or deleted */
    public function execute(string $link, CarbonImmutable $now, ?Closure $report = null): AlbumSync
    {
        $report ??= fn (string $line) => null;

        $album = PhotoAlbum::query()->firstOrCreate(['key' => AlbumLink::key($link)]);

        try {
            $listing = $this->reader->read($link);

            if ($listing->photos === [] && $listing->skippedVideos === 0 && $listing->skippedUnreadable === 0) {
                throw PhotosException::empty();
            }
        } catch (PhotosException $exception) {
            $album->update(['failed_at' => $now->utc(), 'error' => $exception->getMessage()]);

            return new AlbumSync($album->key, $album->name, listed: false, error: $exception->getMessage());
        }

        $album->update(['name' => mb_substr($listing->name, 0, 255)]);

        return $this->mirror($album, $listing, $now, $report);
    }

    /** @param Closure(string): void $report */
    protected function mirror(PhotoAlbum $album, AlbumListing $listing, CarbonImmutable $now, Closure $report): AlbumSync
    {
        $stored = $album->photos()->get()->keyBy('asset_id');

        $listed = collect($listing->photos)->unique(fn (AlbumPhoto $photo) => $photo->id)->keyBy(fn (AlbumPhoto $photo) => $photo->id);

        $sync = new AlbumSync($album->key, $album->name, listed: true, skippedVideos: $listing->skippedVideos, skippedUnreadable: $listing->skippedUnreadable);

        $errors = [];

        $position = 0;

        foreach ($listed as $photo) {
            $position++;

            $existing = $stored->get($photo->id);

            if ($existing !== null && $existing->checksum === $photo->checksum && is_file($this->path($existing->file))) {
                $sync->unchanged++;

                continue;
            }

            $report(sprintf(
                '  %s photo %d of %d (%d x %d, %s, taken %s)...',
                $existing === null ? 'Downloading' : 'Downloading again',
                $position,
                $listed->count(),
                $photo->width,
                $photo->height,
                $photo->rendition,
                $photo->takenAt?->format('Y-m-d') ?? 'unknown',
            ));

            try {
                $this->store($album, $photo, $existing, $now);
            } catch (PhotosException $exception) {
                $sync->failedDownloads++;
                $errors[] = $exception->getMessage();

                $report("    {$exception->getMessage()}");

                continue;
            }

            $existing === null ? $sync->added++ : $sync->replaced++;
        }

        $this->removeLeft($stored, $listed, $sync, $report);

        $album->update([
            'skipped_videos' => $listing->skippedVideos,
            'skipped_unreadable' => $listing->skippedUnreadable,
            ...($sync->added + $sync->replaced + $sync->removed > 0 ? ['changed_at' => $now->utc()] : []),
            ...($errors === []
                ? ['synced_at' => $now->utc()]
                : ['failed_at' => $now->utc(), 'error' => "{$sync->failedDownloads} of {$listed->count()} photos could not be downloaded; they are tried again at the next sync. {$errors[0]}"]),
        ]);

        $sync->error = $errors === [] ? null : $album->error;

        return $sync;
    }

    protected function store(PhotoAlbum $album, AlbumPhoto $photo, ?Photo $existing, CarbonImmutable $now): void
    {
        $file = "{$album->key}/{$this->fileName($photo->id)}.jpg";

        $this->reader->download($photo, $this->path($file));

        $size = @getimagesize($this->path($file)) ?: [$photo->width, $photo->height];

        Photo::query()->updateOrCreate(
            ['photo_album_id' => $album->id, 'asset_id' => $photo->id],
            [
                'fingerprint' => $photo->fingerprint,
                'file' => $file,
                'rendition' => $photo->rendition,
                'checksum' => $photo->checksum,
                'width' => $size[0],
                'height' => $size[1],
                'bytes' => (int) filesize($this->path($file)),
                'taken_at' => $photo->takenAt?->utc(),
                'first_seen_at' => $existing === null ? $now->utc() : $existing->first_seen_at,
            ],
        );
    }

    /**
     * @param  Collection<string, Photo>  $stored
     * @param  Collection<string, AlbumPhoto>  $listed
     * @param  Closure(string): void  $report
     */
    protected function removeLeft(Collection $stored, Collection $listed, AlbumSync $sync, Closure $report): void
    {
        $stored
            ->reject(fn (Photo $photo) => $listed->has($photo->asset_id))
            ->each(function (Photo $photo) use ($sync, $report) {
                $report("  Deleting {$photo->file}, it left the album...");

                File::delete($this->path($photo->file));

                $photo->delete();

                $sync->removed++;
            });
    }

    /** An asset id is a UUID; anything else becomes a hash, so it is always a safe file name. */
    protected function fileName(string $id): string
    {
        return preg_match('/^[A-Za-z0-9-]{1,64}$/', $id) === 1 ? strtolower($id) : hash('xxh128', $id);
    }

    protected function path(string $file): string
    {
        return DataDisk::fromConfig()->photosPath()."/{$file}";
    }
}
