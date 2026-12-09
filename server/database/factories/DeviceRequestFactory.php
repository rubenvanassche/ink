<?php

namespace Database\Factories;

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
            'endpoint' => 'status',
            'device_id' => 'seeed_ee02_a1b2c3',
            'firmware' => '1.71.0',
            'status' => 200,
            'battery_mv' => 3950,
            'rssi' => -61,
            'sleep_seconds' => 3600,
        ];
    }
}
