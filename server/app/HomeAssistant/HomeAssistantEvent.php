<?php

namespace App\HomeAssistant;

use Carbon\CarbonImmutable;

/*
 * One event as Home Assistant returns it, with repeating events already expanded. An all day
 * event has dates without a time zone: `start` is the first day and `end` the day after the
 * last day, both at midnight UTC. A timed event has two moments in UTC.
 */
class HomeAssistantEvent
{
    public function __construct(
        public string $title,
        public bool $allDay,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public ?string $uid = null,
        public ?string $recurrenceId = null,
    ) {}
}
