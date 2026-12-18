<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneDataDiskCommand extends Command
{
    protected $signature = 'prune-data-disk';

    protected $description = 'Delete the device frames of old days and the dithered photos the cache did not use since then';

    public function handle(): int
    {
        $disk = Storage::disk('frames');
        $before = CarbonImmutable::now(config('frame.schedule.timezone'))->subWeeks(config('frame.keep_weeks'))->startOfDay();

        $folders = collect($disk->directories('device'))
            ->filter(fn (string $folder) => basename($folder) < $before->toDateString());

        $folders->each(function (string $folder) use ($disk) {
            $this->line("Deleting frames/{$folder}...");

            $disk->deleteDirectory($folder);
        });

        /*
         * A cache hit touches the file, so its modification time is the last time it was used.
         */
        $photos = collect($disk->files('photo-cache'))
            ->filter(fn (string $file) => $disk->lastModified($file) < $before->getTimestamp());

        $disk->delete($photos->all());

        $this->comment("Deleted {$folders->count()} day folders of device frames and {$photos->count()} unused dithered photos from before {$before->toDateString()}.");

        return self::SUCCESS;
    }
}
