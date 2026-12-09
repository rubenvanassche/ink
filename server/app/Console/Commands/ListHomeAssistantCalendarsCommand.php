<?php

namespace App\Console\Commands;

use App\Calendar\CalendarSource;
use App\HomeAssistant\HomeAssistantCalendars;
use App\HomeAssistant\HomeAssistantException;
use Illuminate\Console\Command;

class ListHomeAssistantCalendarsCommand extends Command
{
    protected $signature = 'list-home-assistant-calendars';

    protected $description = 'List the calendar entities of Home Assistant, to copy into config.yaml';

    public function handle(HomeAssistantCalendars $homeAssistant): int
    {
        $this->info('Asking Home Assistant for its calendars...');

        try {
            $calendars = $homeAssistant->all();
        } catch (HomeAssistantException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Entity', 'Name', 'In config.yaml as'],
            collect($calendars)->map(fn (string $name, string $entityId) => [
                $entityId,
                $name,
                CalendarSource::forEntity($entityId)?->label ?? '',
            ])->values()->all(),
        );

        $this->comment('Home Assistant has '.count($calendars).' calendars.');

        return self::SUCCESS;
    }
}
