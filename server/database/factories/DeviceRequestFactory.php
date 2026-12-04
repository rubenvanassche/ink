<?php

namespace Database\Factories;

use App\Device\Enums\PrevResult;
use App\Device\Enums\WakeReason;
use App\Models\DeviceRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DeviceRequest> */
class DeviceRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'requested_at' => now(),
            'device_id' => 'a1b2c3d4e5f6',
            'firmware' => '0.1.0',
            'wake_reason' => WakeReason::Timer,
            'battery_mv' => 3950,
            'rssi' => -61,
            'wifi_ms' => 820,
            'reset_reason' => 'deepsleep',
            'prev_awake_ms' => 21_000,
            'prev_result' => PrevResult::Ok,
            'failed_wakes' => 0,
            'status' => 200,
            'etag' => '"'.str_repeat('a', 32).'"',
            'sleep_seconds' => 3600,
            'slot_at' => now()->startOfHour(),
            'frame' => 'device/2026-12-04/1500',
        ];
    }
}
