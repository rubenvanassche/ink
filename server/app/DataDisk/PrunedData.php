<?php

namespace App\DataDisk;

class PrunedData
{
    /**
     * @param  array<int, string>  $deviceFolders  paths on the frames disk
     * @param  array<int, string>  $photoCacheFiles  paths on the frames disk
     */
    public function __construct(
        public array $deviceFolders,
        public array $photoCacheFiles,
        public int $deviceRequests,
    ) {}
}
