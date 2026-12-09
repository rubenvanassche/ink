<?php

namespace App\Calendar\Actions;

use App\HomeAssistant\HomeAssistantCalendars;
use App\HomeAssistant\HomeAssistantEvent;
use App\HomeAssistant\HomeAssistantException;
use App\Models\Calendar;
use App\Models\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Replaces the stored events of one calendar in the refresh range with what Home Assistant
 * returns now. The swap happens in one transaction, so a reader sees either the old or the new
 * events and never an empty calendar. When Home Assistant fails, the stored events stay and
 * the calendar keeps the error for the status block. The error stays after a later success,
 * so the status block can show it as the last error, no longer current.
 */
class RefreshCalendarAction
{
    public function __construct(protected HomeAssistantCalendars $homeAssistant) {}

    /**
     * @return int the number of events stored for the range
     *
     * @throws HomeAssistantException
     */
    public function execute(string $entityId, CarbonImmutable $now): int
    {
        $calendar = Calendar::query()->firstOrCreate(['entity_id' => $entityId]);

        [$from, $until] = $this->range($now);

        try {
            $events = $this->homeAssistant->events($entityId, $from, $until);
        } catch (HomeAssistantException $exception) {
            $calendar->update(['failed_at' => $now->utc(), 'error' => $exception->getMessage()]);

            throw $exception;
        }

        $rows = collect($events)
            ->map(fn (HomeAssistantEvent $event) => $this->row($calendar, $event))
            ->unique('key')
            ->values();

        DB::transaction(function () use ($calendar, $rows, $from, $until, $now) {
            CalendarEvent::query()->whereBelongsTo($calendar)->overlapping($from, $until)->delete();

            $rows->chunk(200)->each(fn ($chunk) => CalendarEvent::query()->upsert(
                $chunk->all(),
                ['calendar_id', 'key'],
                ['title', 'all_day', 'starts_on', 'ends_on', 'starts_at', 'ends_at'],
            ));

            $calendar->update([
                'refreshed_at' => $now->utc(),
                'refreshed_from' => $from->utc(),
                'refreshed_until' => $until->utc(),
            ]);
        });

        return $rows->count();
    }

    /**
     * The frame shows six weeks from the Monday of the current week. The range starts one week
     * earlier, so last week stays right for a while, and runs 26 weeks ahead, so the time travel
     * page can show the six weeks of any moment in the next 20 weeks.
     *
     * @return array{CarbonImmutable, CarbonImmutable} two local midnights
     */
    public function range(CarbonImmutable $now): array
    {
        $monday = $now->setTimezone(config('frame.schedule.timezone'))->startOfWeek(CarbonImmutable::MONDAY);

        return [$monday->subWeek(), $monday->addWeeks(26)];
    }

    /**
     * An event is identified by everything that makes it a separate entry on the frame, so the
     * same event in one answer is stored once and every occurrence of a repeating event apart.
     *
     * @return array<string, mixed>
     */
    protected function row(Calendar $calendar, HomeAssistantEvent $event): array
    {
        $key = hash('xxh128', json_encode([
            $event->uid ?? $event->title,
            $event->recurrenceId,
            $event->allDay,
            $event->start->format('Y-m-d H:i:s'),
            $event->end->format('Y-m-d H:i:s'),
        ]));

        return [
            'calendar_id' => $calendar->id,
            'key' => $key,
            'title' => mb_substr($event->title, 0, 255),
            'all_day' => $event->allDay,
            'starts_on' => $event->allDay ? $event->start->format('Y-m-d') : null,
            'ends_on' => $event->allDay ? $event->end->format('Y-m-d') : null,
            'starts_at' => $event->allDay ? null : $event->start->format('Y-m-d H:i:s'),
            'ends_at' => $event->allDay ? null : $event->end->format('Y-m-d H:i:s'),
        ];
    }
}
