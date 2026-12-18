<?php

namespace Database\Factories;

use App\Models\TesseraeDevice;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TesseraeDevice> */
class TesseraeDeviceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'device_id' => 'seeed_ee02_a1b2c3',
            'mac' => 'aa:bb:cc:a1:b2:c3',
            'firmware' => '1.71.0',
        ];
    }
}
