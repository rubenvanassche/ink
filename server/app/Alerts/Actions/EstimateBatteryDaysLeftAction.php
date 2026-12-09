<?php

namespace App\Alerts\Actions;

use App\Models\DeviceRequest;
use Carbon\CarbonImmutable;

/*
 * A rough number of days until the battery reaches `battery.cutoff_mv`: a straight line through
 * the plausible voltages of the last 14 days, which must span at least 2 days. Null when there
 * is too little history or the voltage does not fall. A placeholder for the prediction of
 * milestone 10, which knows the curve of the real cell.
 */
class EstimateBatteryDaysLeftAction
{
    public function execute(CarbonImmutable $now): ?int
    {
        $readings = DeviceRequest::query()
            ->whereNotNull('battery_mv')
            ->where('battery_mv', '>=', config('frame.battery.plausible_min_mv'))
            ->where('requested_at', '>=', $now->subDays(14))
            ->where('requested_at', '<=', $now)
            ->orderBy('requested_at')
            ->get(['requested_at', 'battery_mv']);

        if ($readings->count() < 2) {
            return null;
        }

        $first = $readings->first()->requested_at;

        if ($first->diffInDays($readings->last()->requested_at) < 2) {
            return null;
        }

        $points = $readings->map(fn (DeviceRequest $reading) => [$first->diffInSeconds($reading->requested_at) / 86400, $reading->battery_mv]);

        $meanDay = $points->avg(fn (array $point) => $point[0]);
        $meanVoltage = $points->avg(fn (array $point) => $point[1]);

        $slope = $points->sum(fn (array $point) => ($point[0] - $meanDay) * ($point[1] - $meanVoltage))
            / $points->sum(fn (array $point) => ($point[0] - $meanDay) ** 2);

        if ($slope >= 0) {
            return null;
        }

        return max(0, (int) floor(($readings->last()->battery_mv - config('frame.battery.cutoff_mv')) / -$slope));
    }
}
