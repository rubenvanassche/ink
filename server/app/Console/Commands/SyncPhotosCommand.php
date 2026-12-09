<?php

namespace App\Console\Commands;

use App\Photos\Actions\DetectFacesAction;
use App\Photos\Actions\SyncPhotosAction;
use Illuminate\Console\Command;
use Throwable;

class SyncPhotosCommand extends Command
{
    protected $signature = 'sync-photos';

    protected $description = 'Mirror the iCloud shared albums of photos.albums in config.yaml to the photos folder, then search the faces of new photos.';

    public function handle(SyncPhotosAction $syncPhotos, DetectFacesAction $detectFaces): int
    {
        $failed = $syncPhotos->execute(fn (string $line) => $this->line($line));

        /*
         * When Chrome cannot be reached the sync still counts as done: the new photos are
         * cropped without faces until the next run finds them.
         */
        try {
            $faces = $detectFaces->execute(fn (string $line) => $this->line($line));

            $this->line("Searched faces in {$faces['searched']} photos, {$faces['failed']} failed.");
        } catch (Throwable $exception) {
            $this->warn("Faces were not searched: {$exception->getMessage()}");
        }

        if ($failed > 0) {
            $this->error("{$failed} albums failed.");

            return self::FAILURE;
        }

        $this->comment('Done.');

        return self::SUCCESS;
    }
}
