<?php

namespace App\Alerts\Actions;

use App\Alerts\AlertConditions;
use App\Alerts\Enums\AlertCondition;
use App\Device\SlotSchedule;
use App\HomeAssistant\HomeAssistantException;
use App\HomeAssistant\HomeAssistantNotifier;
use App\Models\Alert;
use Carbon\CarbonImmutable;

/*
 * The notifications of docs/ARCHITECTURE.md section 15. Each condition notifies once: the first
 * check that sees it opens an alert and sends it, later checks leave it alone, and the first
 * check that sees it clear closes the alert, so the next time it holds notifies again. Nothing
 * goes out outside the schedule's hours; the alert waits for the first hour. A send that fails
 * is tried again at the next check. Without `notifications.service` nothing is checked or
 * stored at all.
 */
class CheckAlertsAction
{
    public function __construct(
        protected AlertConditions $conditions,
        protected HomeAssistantNotifier $notifier,
        protected SlotSchedule $schedule,
    ) {}

    /** @return array<string, string> what happened, per condition */
    public function execute(CarbonImmutable $now): array
    {
        if (! $this->notifier->isConfigured()) {
            return [];
        }

        return collect(AlertCondition::cases())
            ->mapWithKeys(fn (AlertCondition $condition) => [$condition->label() => $this->check($condition, $now)])
            ->all();
    }

    protected function check(AlertCondition $condition, CarbonImmutable $now): string
    {
        $now = $now->utc();

        $alert = Alert::query()->open($condition)->latest('raised_at')->first();

        $message = $this->conditions->message($condition, $now, raised: $alert !== null);

        if ($message === null && $alert === null) {
            return 'Fine.';
        }

        if ($message === null) {
            $alert->update(['cleared_at' => $now]);

            return 'Cleared, it notifies again the next time.';
        }

        $alert ??= Alert::query()->create(['condition' => $condition, 'message' => $message, 'raised_at' => $now]);

        if ($alert->notified_at !== null) {
            return "Holds, notified at {$alert->notified_at->setTimezone($this->schedule->timezone)->format('Y-m-d H:i')}.";
        }

        if (! $this->schedule->isWithinHours($now)) {
            return 'Holds, the notification waits for the schedule\'s hours.';
        }

        try {
            $this->notifier->send('Familieframe', $alert->message);
        } catch (HomeAssistantException $exception) {
            $alert->update(['failed_at' => $now, 'error' => $exception->getMessage()]);

            return "Holds, sending failed (tried again at the next check): {$exception->getMessage()}";
        }

        $alert->update(['notified_at' => $now, 'error' => null]);

        return "Notified: {$alert->message}";
    }
}
