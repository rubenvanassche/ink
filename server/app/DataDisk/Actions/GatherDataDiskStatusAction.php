<?php

namespace App\DataDisk\Actions;

use App\DataDisk\ConfigFileStatus;
use App\DataDisk\DataDisk;
use App\DataDisk\DataDiskStatus;
use App\Device\SlotSchedule;
use App\Models\DeviceRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/*
 * What the owner looks at on the NAS to see that the deployment is healthy. A database that
 * is not ready shows as an error instead of breaking the page.
 */
class GatherDataDiskStatusAction
{
    public function __construct(
        protected ConfigFileStatus $configFile,
        protected SlotSchedule $schedule,
    ) {}

    public function execute(): DataDiskStatus
    {
        $root = Storage::disk('frames')->path('');

        $lastDeviceRequestAt = null;
        $databaseError = null;

        try {
            $lastDeviceRequestAt = DeviceRequest::query()->latest('requested_at')->first()?->requested_at;
        } catch (QueryException $exception) {
            $databaseError = $exception->getMessage();
        }

        return new DataDiskStatus(
            dataPath: DataDisk::fromConfig()->root,
            configFile: $this->configFile,
            schedule: $this->schedule,
            deviceFrames: count(glob("{$root}/device/*/*/frame.bin") ?: []),
            framesBytes: $this->size($root),
            lastDeviceRequestAt: $lastDeviceRequestAt,
            databaseError: $databaseError,
            version: config('frame.version') ?: 'development',
        );
    }

    protected function size(string $folder): int
    {
        if (! is_dir($folder)) {
            return 0;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS));

        return collect($files)
            ->filter(fn (SplFileInfo $file) => $file->isFile() && ! $file->isLink())
            ->sum(fn (SplFileInfo $file) => $file->getSize());
    }
}
