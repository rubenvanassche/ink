<?php

namespace App\Console\Commands;

use App\HomeAssistant\HomeAssistantException;
use App\HomeAssistant\HomeAssistantNotifier;
use Illuminate\Console\Command;

class SendTestNotificationCommand extends Command
{
    protected $signature = 'send-test-notification
        {--service= : A notify service such as notify.mobile_app_telefoon, instead of notifications.service of config.yaml}';

    protected $description = 'Send one test notification through Home Assistant, to check the notify service';

    public function handle(HomeAssistantNotifier $notifier): int
    {
        $service = $this->option('service') ?? config('frame.notifications.service');

        if (blank($service)) {
            $this->error('No notify service: set notifications.service in config.yaml, or pass --service=notify.<name>. `php artisan inspect-home-assistant-household` lists them.');

            return self::FAILURE;
        }

        if (preg_match('/^notify\.\w+$/', $service) !== 1) {
            $this->error("`{$service}` is not a notify service such as notify.mobile_app_telefoon.");

            return self::FAILURE;
        }

        $this->info("Sending a test notification through {$service}...");

        try {
            $notifier->send('Familieframe', 'Dit is een testbericht van het familieframe. Meldingen werken.', $service);
        } catch (HomeAssistantException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->comment('Home Assistant accepted the notification. Check the phone.');

        return self::SUCCESS;
    }
}
