<?php

namespace App\DataDisk\Actions;

use App\DataDisk\PrunedData;
use App\Models\DeviceRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use SplFileInfo;

/*
 * Deletes what the device left behind before a moment: the folders of device frames (the
 * frame, its ink preview and render details) of earlier days, the device log rows, and
 * dithered photos the cache did not use since. The preview renders of the scenarios are not
 * device data and stay. Only folders and files inside the frames disk are deleted; a
 * symbolic link is never followed.
 */
class PruneDataDiskAction
{
    public function execute(CarbonImmutable $before, bool $dryRun = false): PrunedData
    {
        $root = realpath(Storage::disk('frames')->path(''));

        $deviceFolders = $this->deviceFolders($root, $before->setTimezone(config('frame.schedule.timezone'))->toDateString());
        $photoCacheFiles = $this->photoCacheFiles($root, $before);

        $deviceRequests = DeviceRequest::query()->where('requested_at', '<', $before->utc());

        if ($dryRun) {
            return new PrunedData($deviceFolders, $photoCacheFiles, $deviceRequests->count());
        }

        collect($deviceFolders)->each(fn (string $folder) => File::deleteDirectory("{$root}/{$folder}"));
        collect($photoCacheFiles)->each(fn (string $file) => File::delete("{$root}/{$file}"));

        return new PrunedData($deviceFolders, $photoCacheFiles, $deviceRequests->delete());
    }

    /**
     * Device frames live in a folder per local day, `device/2026-12-04`.
     *
     * @return array<int, string>
     */
    protected function deviceFolders(string $root, string $beforeDate): array
    {
        if (! is_dir("{$root}/device")) {
            return [];
        }

        return collect(File::directories("{$root}/device"))
            ->filter(fn (string $folder) => $this->isInside($root, $folder))
            ->map(fn (string $folder) => basename($folder))
            ->filter(fn (string $day) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1)
            ->filter(fn (string $day) => $day < $beforeDate)
            ->sort()
            ->map(fn (string $day) => "device/{$day}")
            ->values()
            ->all();
    }

    /**
     * A cache hit touches the file, so its modification time is the last time it was used.
     *
     * @return array<int, string>
     */
    protected function photoCacheFiles(string $root, CarbonImmutable $before): array
    {
        if (! is_dir("{$root}/photo-cache")) {
            return [];
        }

        return collect(File::files("{$root}/photo-cache"))
            ->filter(fn (SplFileInfo $file) => $this->isInside($root, $file->getPathname()))
            ->filter(fn (SplFileInfo $file) => $file->getMTime() < $before->getTimestamp())
            ->map(fn (SplFileInfo $file) => "photo-cache/{$file->getFilename()}")
            ->sort()
            ->values()
            ->all();
    }

    protected function isInside(string $root, string $path): bool
    {
        if (is_link($path)) {
            return false;
        }

        $real = realpath($path);

        return $real !== false && str_starts_with($real, $root.DIRECTORY_SEPARATOR);
    }
}
