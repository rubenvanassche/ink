<?php

namespace App\Device;

use App\Models\DeviceRequest;

/*
 * Battery step 1 of docs/ARCHITECTURE.md section 14, the one rule the Batterij widget and the
 * battery notification share. A placeholder until milestone 10: below `battery.widget_below_mv`
 * counts as low, and the percentage is a straight line from `battery.cutoff_mv` (0%) to
 * `battery.full_mv` (100%), which a lithium cell does not follow.
 */
class Battery
{
    /*
     * The voltage of the latest request that reported a plausible one.
     */
    public function lastReportedMv(): ?int
    {
        return DeviceRequest::query()
            ->whereNotNull('battery_mv')
            ->where('battery_mv', '>=', config('frame.battery.plausible_min_mv'))
            ->latest('requested_at')
            ->value('battery_mv');
    }

    public function isLow(int $voltage): bool
    {
        return $voltage < config('frame.battery.widget_below_mv');
    }

    /*
     * A resting cell recovers a little, so a reading that wavers around the bound does not count
     * as charged: that takes 100 mV above it.
     */
    public function isCharged(int $voltage): bool
    {
        return $voltage >= config('frame.battery.widget_below_mv') + 100;
    }

    public function percent(int $voltage): int
    {
        $cutoff = config('frame.battery.cutoff_mv');

        $percent = (int) round(100 * ($voltage - $cutoff) / (config('frame.battery.full_mv') - $cutoff));

        return max(0, min(100, $percent));
    }
}
