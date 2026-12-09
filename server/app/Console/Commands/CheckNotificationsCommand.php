<?php

namespace App\Console\Commands;

use App\Alerts\Actions\CheckAlertsAction;
use App\Alerts\AlertConditions;
use App\Alerts\Enums\AlertCondition;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CheckNotificationsCommand extends Command
{
    protected $signature = 'check-notifications';

    protected $description = 'Notify the phone through Home Assistant when the device is silent or its battery is low, once per time it happens';

    public function handle(CheckAlertsAction $checkAlerts, AlertConditions $conditions): int
    {
        $now = CarbonImmutable::now();

        $results = $checkAlerts->execute($now);

        if ($results === []) {
            $this->comment('Notifications are off: notifications.service is not set in config.yaml. Nothing is sent or stored. What would hold now:');

            foreach (AlertCondition::cases() as $condition) {
                $this->line("  {$condition->label()}: ".($conditions->message($condition, $now) ?? 'fine.'));
            }

            return self::SUCCESS;
        }

        foreach ($results as $condition => $result) {
            $this->line("{$condition}: {$result}");
        }

        $this->comment('Checked '.count($results).' conditions.');

        return self::SUCCESS;
    }
}
