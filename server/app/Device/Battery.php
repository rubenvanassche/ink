<?php

namespace App\Device;

use App\Models\DeviceRequest;

/*
 * The rule of the Batterij widget, a placeholder until milestone 10: a lithium cell does not
 * follow the straight line of `percent()`.
 */
class Battery
{
    public function lastReportedMv(): ?int
    {
        return DeviceRequest::query()
            ->whereNotNull('battery_mv')
            ->latest('requested_at')
            ->value('battery_mv');
    }

    public function isLow(int $voltage): bool
    {
        return $voltage < config('frame.battery.widget_below_mv');
    }

    public function percent(int $voltage): int
    {
        $empty = config('frame.battery.empty_mv');

        $percent = (int) round(100 * ($voltage - $empty) / (config('frame.battery.full_mv') - $empty));

        return max(0, min(100, $percent));
    }
}
