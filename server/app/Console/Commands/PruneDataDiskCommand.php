<?php

namespace App\Console\Commands;

use App\DataDisk\Actions\PruneDataDiskAction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class PruneDataDiskCommand extends Command
{
    protected $signature = 'prune-data-disk
        {--dry-run : Only list what would be deleted}';

    protected $description = 'Delete device frames, device log rows and unused dithered photos older than storage.keep_weeks';

    public function handle(PruneDataDiskAction $pruneDataDisk): int
    {
        $weeks = config('frame.storage.keep_weeks');
        $dryRun = (bool) $this->option('dry-run');

        $before = CarbonImmutable::now(config('frame.schedule.timezone'))->subWeeks($weeks)->startOfDay();

        $verb = $dryRun ? 'Would delete' : 'Deleted';

        $this->info(($dryRun ? 'Dry run: nothing is deleted. ' : '')."Pruning device data from before {$before->format('Y-m-d H:i')} ({$weeks} ".Str::plural('week', $weeks).')...');

        $pruned = $pruneDataDisk->execute($before, $dryRun);

        collect($pruned->deviceFolders)->each(fn (string $folder) => $this->line("{$verb} frames/{$folder}"));
        collect($pruned->photoCacheFiles)->each(fn (string $file) => $this->line("{$verb} frames/{$file}"));

        $folders = count($pruned->deviceFolders);
        $photos = count($pruned->photoCacheFiles);

        $this->comment("{$verb} {$folders} device frame ".Str::plural('folder', $folders)
            .", {$photos} unused dithered ".Str::plural('photo', $photos)
            ." and {$pruned->deviceRequests} device log ".Str::plural('row', $pruned->deviceRequests).'.');

        return self::SUCCESS;
    }
}
