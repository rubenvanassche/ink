<?php

use Illuminate\Support\Facades\Schedule;

/*
 * The times are local times of `app.schedule_timezone`. An overlap lock expires after the
 * given minutes, so a container restart during a run never blocks a job for long.
 */
Schedule::command('render-device-frame')->everyMinute()->withoutOverlapping(10);

Schedule::command('refresh-calendars')->everyFifteenMinutes()->withoutOverlapping(10);

Schedule::command('prune-data-disk')->dailyAt('03:30')->withoutOverlapping(30);

Schedule::command('model:prune')->dailyAt('03:30')->withoutOverlapping(30);

Schedule::command('sync-contacts')->dailyAt('04:00')->withoutOverlapping(60);

Schedule::command('sync-photos')->dailyAt('04:30')->withoutOverlapping(240);
