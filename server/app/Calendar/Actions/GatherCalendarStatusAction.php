<?php

namespace App\Calendar\Actions;

use App\Calendar\CalendarSource;
use App\Calendar\CalendarStatus;
use App\Models\Calendar;

/*
 * Every calendar entity of config.yaml with its stored events and the state of its last
 * refresh, one row per entity so a failing one shows, labelled with its legend entry. An
 * entity that was never refreshed shows without numbers.
 */
class GatherCalendarStatusAction
{
    /** @return array<int, CalendarStatus> */
    public function execute(): array
    {
        $sources = CalendarSource::all();

        $stored = Calendar::query()
            ->withCount('events')
            ->whereIn('entity_id', CalendarSource::entities())
            ->get()
            ->keyBy('entity_id');

        return $sources
            ->flatMap(fn (CalendarSource $source) => collect($source->entities)->map(function (string $entity) use ($source, $stored) {
                $model = $stored->get($entity);

                return new CalendarStatus(
                    entity: $entity,
                    label: $source->label,
                    colour: $source->color->inkName(),
                    events: $model?->events_count ?? 0,
                    refreshedAt: $model?->refreshed_at,
                    refreshedFrom: $model?->refreshed_from,
                    refreshedUntil: $model?->refreshed_until,
                    failedAt: $model?->failed_at,
                    error: $model?->error,
                );
            }))
            ->values()
            ->all();
    }
}
