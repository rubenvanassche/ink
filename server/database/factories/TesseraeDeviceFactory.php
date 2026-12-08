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
            'announced_id' => 'Seeed_EE02_a1b2c3',
            'kind' => 'seeed_ee02',
            'firmware' => '1.71.0',
        ];
    }

    public function approved(): self
    {
        return $this->state(['approved_at' => now()]);
    }
}
