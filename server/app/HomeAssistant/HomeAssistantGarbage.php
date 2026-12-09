<?php

namespace App\HomeAssistant;

use App\Garbage\GarbageCollection;
use App\Garbage\GarbageSchedule;
use Carbon\CarbonImmutable;

/*
 * The garbage collections from a calendar entity of Home Assistant, and every assumption this
 * application makes about it beyond the calendar endpoint itself (HomeAssistantCalendars).
 * Checked on 9 December 2026 against Home Assistant 2026.12.1 with the afvalbeheer integration
 * and its RecycleApp collector.
 *
 * The calendar has one all day event per waste type and collection day, with the type as its
 * title (`PMD`, `GFT`, `Restafval`, `Papier`); three types on one day are three events.
 * Other garbage integrations may join several types in one title (`PMD, GFT`), so a title is
 * split on commas. A timed event counts for the local day it starts on.
 *
 * The integration also makes a sensor per type, with the next date as text in its state
 * (`Tuesday, 15 Dec`) and as `Sort_date` and `Days_until` attributes. The calendar is used
 * instead: one entity and one request give every type and every coming date, and every
 * garbage integration of Home Assistant offers a calendar.
 */
class HomeAssistantGarbage
{
    public function __construct(protected HomeAssistantCalendars $calendars) {}

    /** @throws HomeAssistantException */
    public function schedule(CarbonImmutable $moment): GarbageSchedule
    {
        $entity = config('frame.garbage.entity');

        if (blank($entity)) {
            throw HomeAssistantException::missingKey('garbage.entity', 'Afval does not appear');
        }

        $timezone = config('frame.schedule.timezone');
        $today = $moment->setTimezone($timezone)->startOfDay();

        $collections = collect($this->calendars->events($entity, $today, $today->addDays(15)))
            ->flatMap(function (HomeAssistantEvent $event) use ($timezone) {
                $date = $event->allDay ? $event->start->format('Y-m-d') : $event->start->setTimezone($timezone)->format('Y-m-d');

                return collect(explode(',', $event->title))
                    ->map(fn (string $type) => trim($type))
                    ->filter(fn (string $type) => $type !== '')
                    ->map(fn (string $type) => new GarbageCollection($date, $type));
            })
            ->filter(fn (GarbageCollection $collection) => $collection->date >= $today->format('Y-m-d'))
            ->unique(fn (GarbageCollection $collection) => $collection->date.'|'.mb_strtolower($collection->type))
            ->sortBy('date')
            ->values()
            ->all();

        return new GarbageSchedule($entity, $moment, $collections);
    }
}
