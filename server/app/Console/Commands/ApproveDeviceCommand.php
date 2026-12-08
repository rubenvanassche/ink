<?php

namespace App\Console\Commands;

use App\Models\TesseraeDevice;
use Illuminate\Console\Command;

class ApproveDeviceCommand extends Command
{
    protected $signature = 'approve-device
        {deviceId? : The id of the device, as shown on /preview/device-log. Lists the devices when empty}';

    protected $description = 'Let a device with the Tesserae firmware collect its token on its next wake';

    public function handle(): int
    {
        $deviceId = $this->argument('deviceId');

        if ($deviceId === null) {
            return $this->listDevices();
        }

        $device = TesseraeDevice::query()->where('device_id', $deviceId)->first();

        if ($device === null) {
            $this->error("No device `{$deviceId}` has announced itself. Run the command without an id to list the devices.");

            return self::FAILURE;
        }

        $this->info("Approving `{$device->device_id}` (MAC {$device->mac}, {$device->kind}, firmware {$device->firmware})...");

        $device->approve();

        $this->comment('Approved. The device collects its token on its next wake, within a minute when it is waiting.');

        return self::SUCCESS;
    }

    protected function listDevices(): int
    {
        $devices = TesseraeDevice::query()->orderBy('device_id')->get();

        if ($devices->isEmpty()) {
            $this->comment('No device with the Tesserae firmware has announced itself yet.');

            return self::SUCCESS;
        }

        $this->table(['Device', 'MAC', 'Kind', 'Firmware', 'State', 'Last seen'], $devices->map(fn (TesseraeDevice $device) => [
            $device->device_id,
            $device->mac,
            $device->kind,
            $device->firmware,
            match (true) {
                $device->approved_at === null => 'waiting for approval',
                $device->repair_requested_at !== null => 'asks to pair again',
                $device->token_used_at === null => 'approved, token not collected or not used yet',
                default => 'paired',
            },
            $device->last_seen_at?->setTimezone(config('frame.schedule.timezone'))->format('Y-m-d H:i:s'),
        ]));

        $this->comment("{$devices->count()} ".str('device')->plural($devices->count()).'.');

        return self::SUCCESS;
    }
}
