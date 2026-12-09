<?php

namespace App\Photos\Actions;

use App\DataDisk\ConfigFileStatus;
use App\DataDisk\DataDisk;
use App\DataDisk\Enums\ConfigFileSource;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Photos\AlbumLink;
use App\Photos\AlbumSync;
use App\Photos\PhotosSync;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Mirrors every album of `photos.albums` to `photos/` on the data disk, each on its own: a
 * failing album keeps its photos and does not stop the others. The sync owns `photos/`
 * completely.
 *
 * After the albums, the cleanup deletes the photos of albums that are no longer in
 * config.yaml and every file in `photos/` that no album owns (a file put there by hand). It
 * only runs when config.yaml itself is valid and every album in it was read in this run, so
 * a mistyped link (that album fails), a broken config.yaml (the last valid copy applies) or
 * an iCloud outage never deletes anything.
 */
class SyncPhotosAction
{
    public function __construct(
        protected SyncAlbumAction $syncAlbum,
        protected ConfigFileStatus $configFile,
    ) {}

    /** @param ?Closure(string): void $report receives a line before each album, photo and deletion */
    public function execute(CarbonImmutable $now, ?Closure $report = null): PhotosSync
    {
        $report ??= fn (string $line) => null;

        $links = AlbumLink::configured();

        $albums = [];

        foreach ($links as $index => $link) {
            $report('Syncing album '.($index + 1).'...');

            $albums[] = $this->syncAlbum->execute($link, $now, $report);
        }

        $skipped = $this->cleanupSkipped($albums);

        if ($skipped !== null) {
            return new PhotosSync($albums, cleanedUp: false, cleanupSkipped: $skipped);
        }

        [$removedAlbums, $removedAlbumPhotos] = $this->removeAlbumsNotInConfig(array_map(fn (string $link) => AlbumLink::key($link), $links), $report);

        return new PhotosSync(
            $albums,
            cleanedUp: true,
            removedAlbums: $removedAlbums,
            removedAlbumPhotos: $removedAlbumPhotos,
            strayFiles: $this->removeStrayFiles($report),
        );
    }

    /** @param array<int, AlbumSync> $albums */
    protected function cleanupSkipped(array $albums): ?string
    {
        if ($this->configFile->source !== ConfigFileSource::File || ! $this->configFile->isValid()) {
            return 'config.yaml has errors, so nothing outside the albums is deleted.';
        }

        $unread = collect($albums)->reject(fn (AlbumSync $album) => $album->listed)->count();

        if ($unread > 0) {
            return 'Not every album could be read, so photos of removed albums and stray files stay until a sync reads every album.';
        }

        return null;
    }

    /**
     * @param  array<int, string>  $keys
     * @param  Closure(string): void  $report
     * @return array{0: int, 1: int}
     */
    protected function removeAlbumsNotInConfig(array $keys, Closure $report): array
    {
        $albums = PhotoAlbum::query()->whereNotIn('key', $keys)->withCount('photos')->get();

        $photos = 0;

        foreach ($albums as $album) {
            $report("Deleting the {$album->photos_count} photos of the album \"{$album->name}\", which is no longer in config.yaml...");

            File::deleteDirectory($this->photosPath()."/{$album->key}");

            $photos += $album->photos_count;

            $album->delete();
        }

        return [$albums->count(), $photos];
    }

    /** @param Closure(string): void $report */
    protected function removeStrayFiles(Closure $report): int
    {
        $root = $this->photosPath();

        if (! is_dir($root)) {
            return 0;
        }

        $owned = Photo::query()->pluck('file')->flip();

        $stray = collect(File::allFiles($root, hidden: true))
            ->map(fn (SplFileInfo $file) => $file->getRelativePathname())
            ->reject(fn (string $file) => $owned->has($file))
            ->values();

        $stray->each(function (string $file) use ($root, $report) {
            $report("Deleting {$file}, which no album owns...");

            File::delete("{$root}/{$file}");
        });

        $keys = PhotoAlbum::query()->pluck('key')->flip();

        collect(File::directories($root))
            ->reject(fn (string $directory) => $keys->has(basename($directory)))
            ->filter(fn (string $directory) => ! is_link($directory) && File::allFiles($directory, hidden: true) === [])
            ->each(fn (string $directory) => File::deleteDirectory($directory));

        return $stray->count();
    }

    protected function photosPath(): string
    {
        return DataDisk::fromConfig()->photosPath();
    }
}
