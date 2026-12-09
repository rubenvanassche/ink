<?php

namespace App\Console\Commands;

use App\Photos\Actions\DetectFacesAction;
use App\Photos\Actions\SyncPhotosAction;
use App\Photos\AlbumLink;
use App\Photos\AlbumSync;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class SyncPhotosCommand extends Command
{
    protected $signature = 'sync-photos';

    protected $description = 'Mirror the iCloud shared albums of photos.albums in config.yaml to the photos folder of the data disk.';

    public function handle(SyncPhotosAction $syncPhotos, DetectFacesAction $detectFaces): int
    {
        if (AlbumLink::configured() === []) {
            $this->comment('No album is set in photos.albums of config.yaml, so the frame shows the sample photos.');
        }

        $started = hrtime(true);

        $sync = $syncPhotos->execute(CarbonImmutable::now(), fn (string $line) => $this->line($line));

        foreach ($sync->albums as $index => $album) {
            $this->summary($index + 1, $album);
        }

        if (! $sync->cleanedUp) {
            $this->warn($sync->cleanupSkipped);
        }

        if ($sync->removedAlbums > 0) {
            $this->line("Deleted {$sync->removedAlbumPhotos} ".Str::plural('photo', $sync->removedAlbumPhotos)." of {$sync->removedAlbums} ".Str::plural('album', $sync->removedAlbums).' no longer in config.yaml.');
        }

        if ($sync->strayFiles > 0) {
            $this->line("Deleted {$sync->strayFiles} ".Str::plural('file', $sync->strayFiles).' in the photos folder that no album owns.');
        }

        $this->detectFaces($detectFaces);

        $seconds = round((hrtime(true) - $started) / 1e9, 1);

        if ($sync->failed() > 0) {
            $this->error("{$sync->failed()} of ".count($sync->albums).' '.Str::plural('album', count($sync->albums))." failed after {$seconds} s.");

            return self::FAILURE;
        }

        $this->comment(count($sync->albums) === 0 ? "Done in {$seconds} s." : "Every album is up to date ({$seconds} s).");

        return self::SUCCESS;
    }

    /*
     * New photos get their faces right after the sync. When Chrome cannot be reached the sync
     * still counts as done: those photos are cropped without faces until `detect-faces` or the
     * next sync finds them.
     */
    protected function detectFaces(DetectFacesAction $detectFaces): void
    {
        try {
            $summary = $detectFaces->execute(output: fn (string $line) => $this->line($line));
        } catch (Throwable $exception) {
            $this->warn("Faces were not searched, the face detector could not run: {$exception->getMessage()}");

            return;
        }

        if ($summary['searched'] > 0) {
            $this->info("Searched faces in {$summary['searched']} ".Str::plural('photo', $summary['searched']).", {$summary['failed']} failed.");
        }
    }

    protected function summary(int $position, AlbumSync $album): void
    {
        $name = $album->name === null ? "Album {$position}" : "Album {$position} \"{$album->name}\"";

        if (! $album->listed) {
            $this->error("{$name}: {$album->error}");

            return;
        }

        $parts = collect([
            "{$album->photos()} ".Str::plural('photo', $album->photos()),
            "{$album->added} new",
            $album->replaced > 0 ? "{$album->replaced} downloaded again" : null,
            "{$album->removed} removed",
            $album->failedDownloads > 0 ? "{$album->failedDownloads} failed" : null,
            $album->skippedVideos > 0 ? "{$album->skippedVideos} ".Str::plural('video', $album->skippedVideos).' skipped' : null,
            $album->skippedUnreadable > 0 ? "{$album->skippedUnreadable} without a readable JPEG skipped" : null,
        ])->filter();

        $this->info("{$name}: {$parts->implode(', ')}.");

        if ($album->error !== null) {
            $this->error("  {$album->error}");
        }
    }
}
