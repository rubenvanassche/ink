<?php

namespace App\Calendar\Actions;

use App\Calendar\CalendarEntry;
use Illuminate\Support\Collection;

/*
 * Cleans the events of the calendars before the layout, in two steps. Two entries are the same
 * event when their titles are equal after the event rules, trimmed and without regard to case.
 * Holidays and icons are left as they are.
 *
 * 1. Deduplicate. The same event on the same day shows once, also across calendars. The entries
 *    of one title are taken in this order: all day before timed, longer before shorter, then the
 *    legend order of config.yaml, then the start. An entry goes when every day it touches is
 *    already covered by an entry taken before it. So an all day event covers a timed one on its
 *    day, a bar covers a one day event inside it, and the first calendar wins the colour.
 * 2. Join. All day events of the same legend entry with the same title whose days follow each
 *    other directly (or overlap) become one entry, which the layout draws as one bar. A gap of
 *    one day or more, a weekend included, keeps them apart.
 */
class CombineCalendarEntriesAction
{
    /**
     * @param  Collection<int, CalendarEntry>  $entries
     * @return Collection<int, CalendarEntry>
     */
    public function execute(Collection $entries): Collection
    {
        [$events, $others] = $entries->partition(fn (CalendarEntry $entry) => ! $entry->holiday && $entry->icon === null);

        return $this->join($this->deduplicate($events))
            ->merge($others)
            ->values();
    }

    /**
     * @param  Collection<int, CalendarEntry>  $events
     * @return Collection<int, CalendarEntry>
     */
    protected function deduplicate(Collection $events): Collection
    {
        return $events
            ->groupBy(fn (CalendarEntry $entry) => $entry->key())
            ->flatMap(function (Collection $same) {
                $covered = [];

                return $same
                    ->sortBy([
                        fn (CalendarEntry $a, CalendarEntry $b) => $b->isAllDay() <=> $a->isAllDay(),
                        fn (CalendarEntry $a, CalendarEntry $b) => $b->days() <=> $a->days(),
                        fn (CalendarEntry $a, CalendarEntry $b) => $a->order <=> $b->order,
                        fn (CalendarEntry $a, CalendarEntry $b) => $a->startsAt <=> $b->startsAt,
                    ])
                    ->filter(function (CalendarEntry $entry) use (&$covered) {
                        $days = $this->dates($entry);

                        if (array_diff($days, $covered) === []) {
                            return false;
                        }

                        $covered = [...$covered, ...$days];

                        return true;
                    });
            })
            ->values();
    }

    /**
     * @param  Collection<int, CalendarEntry>  $events
     * @return Collection<int, CalendarEntry>
     */
    protected function join(Collection $events): Collection
    {
        [$allDay, $timed] = $events->partition(fn (CalendarEntry $entry) => $entry->isAllDay());

        $joined = $allDay
            ->groupBy(fn (CalendarEntry $entry) => "{$entry->order}|{$entry->key()}")
            ->flatMap(fn (Collection $same) => $same
                ->sortBy(fn (CalendarEntry $entry) => $entry->firstDay)
                ->reduce(function (Collection $runs, CalendarEntry $entry) {
                    $last = $runs->pop();

                    if ($last === null) {
                        return $runs->push($entry);
                    }

                    if ($entry->firstDay->greaterThan($last->lastDay->addDay())) {
                        return $runs->push($last)->push($entry);
                    }

                    return $runs->push($last->with(lastDay: $last->lastDay->max($entry->lastDay)));
                }, collect()));

        return $joined->merge($timed)->values();
    }

    /** @return array<int, string> */
    protected function dates(CalendarEntry $entry): array
    {
        return collect(range(0, $entry->days() - 1))
            ->map(fn (int $offset) => $entry->firstDay->addDays($offset)->format('Y-m-d'))
            ->all();
    }
}
