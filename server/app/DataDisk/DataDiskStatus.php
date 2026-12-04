<?php

namespace App\DataDisk;

use App\Device\SlotSchedule;
use Carbon\CarbonImmutable;

class DataDiskStatus
{
    public function __construct(
        public string $dataPath,
        public ConfigFileStatus $configFile,
        public SlotSchedule $schedule,
        public int $deviceFrames,
        public int $framesBytes,
        public ?CarbonImmutable $lastDeviceRequestAt,
        public ?string $databaseError,
        public string $version,
    ) {}
}
