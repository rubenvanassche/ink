<?php

namespace App\Photos\Actions;

use App\DataDisk\ConfigFile;
use App\Models\Photo;
use App\Models\PhotoAlbum;
use App\Photos\AlbumLink;
use App\Photos\AlbumPhoto;
use App\Photos\ICloudSharedAlbum;
use App\Photos\PhotosException;
use Closure;
use Illuminate\Support\Facades\Storage;

/*
 * Mirrors every album of `photos.albums` to `<key>/` on the photos disk: new or changed photos
 * are downloaded, photos that left the album are deleted. An album that cannot be read, or
 * that lists nothing, keeps its photos and does not stop the others. With a valid config.yaml,
 * albums that left it are deleted.
 */
class SyncPhotosAction
{
    public function __construct(
        protected ICloudSharedAlbum $iCloud,
        protected ConfigFile $configFile,
    ) {}

    /**
     * @param  Closure(string): void  $report
     * @return int the number of albums that failed
     */
    public function execute(Closure $report): int
    {
        $failed = 0;

        foreach (AlbumLink::configured() as $index => $link) {
            $album = PhotoAlbum::query()->firstOrCreate(['key' => AlbumLink::key($link)]);

            $report('Album '.($index + 1).($album->name === null ? '' : " \"{$album->name}\"").'...');

            try {
                $this->sync($album, $link, $report);

                $album->update(['synced_at' => now()]);
            } catch (PhotosException $exception) {
                $failed++;

                $album->update(['failed_at' => now(), 'error' => $exception->getMessage()]);

                $report("  {$exception->getMessage()}");
            }
        }

        if ($this->configFile->isValid()) {
            $this->removeAlbumsNotInConfig($report);
        }

        return $failed;
    }

    /** @param Closure(string): void $report */
    protected function sync(PhotoAlbum $album, string $link, Closure $report): void
    {
        $listing = $this->iCloud->read($link);

        $album->update(['name' => $listing['name']]);

        $stored = $album->photos()->get()->keyBy('asset_id');
        $listed = collect($listing['photos'])->keyBy('id');

        $stored
            ->reject(fn (Photo $photo) => $listed->has($photo->asset_id))
            ->each(function (Photo $photo) use ($report) {
                $report('  Deleting a photo that left the album...');

                Storage::disk('photos')->delete($photo->file);

                $photo->delete();
            });

        $failed = $listed
            ->reject(fn (AlbumPhoto $photo) => $stored->get($photo->id)?->checksum === $photo->checksum && Storage::disk('photos')->exists($stored->get($photo->id)->file))
            ->filter(fn (AlbumPhoto $photo) => ! $this->download($album, $photo, $report));

        $report("  {$listed->count()} photos.");

        if ($failed->isNotEmpty()) {
            throw new PhotosException("{$failed->count()} of {$listed->count()} photos could not be downloaded; the next sync tries them again.");
        }
    }

    /** @param Closure(string): void $report */
    protected function download(PhotoAlbum $album, AlbumPhoto $photo, Closure $report): bool
    {
        $file = "{$album->key}/".(preg_match('/^[A-Za-z0-9-]+$/', $photo->id) === 1 ? strtolower($photo->id) : md5($photo->id)).'.jpg';

        $report('  Downloading a photo taken '.($photo->takenAt?->format('Y-m-d') ?? 'on an unknown day').'...');

        try {
            $this->iCloud->download($photo, Storage::disk('photos')->path($file));
        } catch (PhotosException $exception) {
            $report("    {$exception->getMessage()}");

            return false;
        }

        [$width, $height] = getimagesize(Storage::disk('photos')->path($file));

        Photo::query()->updateOrCreate(['photo_album_id' => $album->id, 'asset_id' => $photo->id], [
            'fingerprint' => $photo->fingerprint,
            'file' => $file,
            'checksum' => $photo->checksum,
            'width' => $width,
            'height' => $height,
            'taken_at' => $photo->takenAt,
            'faces' => null,
        ]);

        return true;
    }

    /** @param Closure(string): void $report */
    protected function removeAlbumsNotInConfig(Closure $report): void
    {
        $keys = array_map(AlbumLink::key(...), AlbumLink::configured());

        PhotoAlbum::query()->whereNotIn('key', $keys)->get()->each(function (PhotoAlbum $album) use ($report) {
            $report('Deleting the photos of an album that is no longer in config.yaml...');

            Storage::disk('photos')->deleteDirectory($album->key);

            $album->delete();
        });
    }
}
