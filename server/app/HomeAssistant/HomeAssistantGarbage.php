<?php

namespace App\HomeAssistant;

use App\Garbage\GarbageCollection;
use App\Garbage\GarbageSchedule;
use Carbon\CarbonImmutable;

/*
 * The garbage collections of the next 15 days from the calendar of `garbage.entity` (the
 * afvalbeheer integration): one all day event per waste type and collection day, with the type
 * as its title.
 */
class HomeAssistantGarbage
{
    public function __construct(protected HomeAssistantCalendars $calendars) {}

    public function stored(): StoredAnswer
    {
        return new StoredAnswer('home-assistant:garbage:'.config('frame.garbage.entity'), GarbageSchedule::class, pauseMinutes: 60, keepMinutes: 2880);
    }

    public function fresh(): ?GarbageSchedule
    {
        return $this->stored()->fresh(fn () => $this->schedule(CarbonImmutable::now()));
    }

    public function schedule(CarbonImmutable $moment): GarbageSchedule
    {
        $entity = config('frame.garbage.entity');

        if (blank($entity)) {
            throw new HomeAssistantException('garbage.entity is not set in config.yaml, so Afval does not appear.');
        }

        $today = $moment->setTimezone(config('frame.schedule.timezone'))->startOfDay();

        return new GarbageSchedule($moment, collect($this->calendars->events($entity, $today, $today->addDays(15)))
            ->map(fn (HomeAssistantEvent $event) => new GarbageCollection($event->start->format('Y-m-d'), $event->title))
            ->filter(fn (GarbageCollection $collection) => $collection->date >= $today->format('Y-m-d'))
            ->sortBy('date')
            ->values()
            ->all());
    }
}
