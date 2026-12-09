<?php

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('render-device-frame')->everyMinute()->withoutOverlapping();

Schedule::command('refresh-calendars')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('check-notifications')->everyFiveMinutes()->withoutOverlapping();

/*
 * The scheduler container runs in UTC, and an event's timezone is fixed when this file loads,
 * before config.yaml applies. The time is checked when the scheduler decides instead, so
 * 03:30 (and 04:00 and 04:30 below) are local times in the timezone of config.yaml.
 */
Schedule::command('prune-data-disk')
    ->everyMinute()
    ->when(fn () => CarbonImmutable::now(config('frame.schedule.timezone'))->format('H:i') === '03:30')
    ->description('Every night at 03:30 in the timezone of config.yaml')
    ->withoutOverlapping();

Schedule::command('sync-contacts')
    ->everyMinute()
    ->when(fn () => CarbonImmutable::now(config('frame.schedule.timezone'))->format('H:i') === '04:00')
    ->description('Every night at 04:00 in the timezone of config.yaml')
    ->withoutOverlapping();

Schedule::command('sync-photos')
    ->everyMinute()
    ->when(fn () => CarbonImmutable::now(config('frame.schedule.timezone'))->format('H:i') === '04:30')
    ->description('Every night at 04:30 in the timezone of config.yaml')
    ->withoutOverlapping();
