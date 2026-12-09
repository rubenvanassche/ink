<?php

namespace App\Console\Commands;

use App\Calendar\Actions\RefreshCalendarAction;
use App\Calendar\CalendarSource;
use App\HomeAssistant\HomeAssistantException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RefreshCalendarsCommand extends Command
{
    protected $signature = 'refresh-calendars';

    protected $description = 'Store the events of every calendar in config.yaml from Home Assistant';

    public function handle(RefreshCalendarAction $refreshCalendar): int
    {
        $calendars = collect(CalendarSource::entities());

        if ($calendars->isEmpty()) {
            $this->comment('config.yaml lists no calendars, so there is nothing to refresh.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now();

        [$from, $until] = $refreshCalendar->range($now);

        $this->info("Refreshing {$calendars->count()} ".Str::plural('calendar', $calendars->count())." from {$from->format('Y-m-d')} to {$until->format('Y-m-d')}...");

        $failed = 0;

        foreach ($calendars as $entity) {
            $this->line("Refreshing {$entity}...");

            try {
                $events = $refreshCalendar->execute($entity, $now);

                $this->line("  Stored {$events} ".Str::plural('event', $events).'.');
            } catch (HomeAssistantException $exception) {
                $failed++;

                $this->error("  {$exception->getMessage()} The stored events stay.");
            }
        }

        if ($failed > 0) {
            $this->error("{$failed} of {$calendars->count()} ".Str::plural('calendar', $calendars->count()).' failed.');

            return self::FAILURE;
        }

        $this->comment('All calendars are up to date.');

        return self::SUCCESS;
    }
}
