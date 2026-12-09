<?php

namespace App\Alerts;

use App\Alerts\Actions\EstimateBatteryDaysLeftAction;
use App\Alerts\Enums\AlertCondition;
use App\Device\Battery;
use App\Device\SlotSchedule;
use App\Models\DeviceRequest;
use Carbon\CarbonImmutable;

/*
 * Whether a condition of docs/ARCHITECTURE.md section 15 holds, with the Dutch message for the
 * phone. Every request in the device log counts, so the simulator counts too; that is why
 * nothing is sent without `notifications.service`.
 */
class AlertConditions
{
    public function __construct(
        protected SlotSchedule $schedule,
        protected Battery $battery,
        protected EstimateBatteryDaysLeftAction $estimateBatteryDaysLeft,
    ) {}

    /*
     * The message when the condition holds, null when it does not. A low battery that already
     * notified only clears once the battery is charged, so a voltage that wavers around the
     * bound does not notify twice.
     */
    public function message(AlertCondition $condition, CarbonImmutable $now, bool $raised = false): ?string
    {
        return match ($condition) {
            AlertCondition::SilentDevice => $this->silentDevice($now),
            AlertCondition::LowBattery => $this->lowBattery($now, $raised),
        };
    }

    /*
     * Silence counts from the moment the device was told to come back (its request plus the
     * sleep the server gave it), and only within the schedule's hours: a night, or the 24 hours
     * of sleep below the battery cutoff, are no silence. A device that never called in (a fresh
     * install) is not silent.
     */
    protected function silentDevice(CarbonImmutable $now): ?string
    {
        $last = DeviceRequest::query()->latest('requested_at')->latest('id')->first();

        if ($last === null) {
            return null;
        }

        $expectedBack = $last->requested_at->addSeconds($last->sleep_seconds ?? 0);
        $threshold = config('frame.notifications.silent_after_minutes');

        if ($this->schedule->minutesWithinHoursBetween($expectedBack, $now) < $threshold) {
            return null;
        }

        $lastContact = $last->requested_at->setTimezone($this->schedule->timezone)->locale('nl')->isoFormat('dddd D MMMM [om] H:mm');

        return "Het familieframe heeft zich al {$this->duration($threshold)} niet gemeld. Het laatste contact was {$lastContact}.";
    }

    protected function lowBattery(CarbonImmutable $now, bool $raised): ?string
    {
        $voltage = $this->battery->lastReportedMv();

        if ($voltage === null) {
            return null;
        }

        if ($raised && $this->battery->isCharged($voltage)) {
            return null;
        }

        if (! $raised && ! $this->battery->isLow($voltage)) {
            return null;
        }

        $days = $this->estimateBatteryDaysLeft->execute($now);

        if ($days === null) {
            return "De batterij van het familieframe is bijna leeg ({$voltage} mV). Laad hem binnenkort op.";
        }

        $left = $days === 1 ? 'nog ongeveer 1 dag' : "nog ongeveer {$days} dagen";

        return "De batterij van het familieframe is bijna leeg ({$voltage} mV, {$left}). Laad hem binnenkort op.";
    }

    protected function duration(int $minutes): string
    {
        if ($minutes % 60 === 0) {
            return ($minutes / 60).' uur';
        }

        return "{$minutes} minuten";
    }
}
