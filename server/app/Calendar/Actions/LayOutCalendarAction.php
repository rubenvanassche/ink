<?php

namespace App\Calendar\Actions;

use App\Calendar\CalendarEntry;
use App\Frame\Data\BarSegmentData;
use App\Frame\Data\DayData;
use App\Frame\Data\Enums\BarPosition;
use App\Frame\Data\EventData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/*
 * Turns calendar entries into the six weeks of the grid, from the Monday of the week of today.
 *
 * - An all day entry of several days is a bar across its days, in one of two tracks. Tracks
 *   are given per week row, the bar that starts first (then the longest) first. A bar that
 *   crosses a row boundary continues on the next row and repeats its label there. The label
 *   may run over all days of the bar in that row. A bar that finds both tracks taken on a row
 *   becomes an ordinary line on each of its days in that row.
 * - Every other entry is a line on each day it touches: holidays first, then all day entries,
 *   then timed entries by start time. Ties follow the calendar order of config.yaml.
 * - A day has room for three lines, bars and empty tracks included. When the lines do not fit,
 *   the day shows one line less and a last line "+N" with the number it does not show.
 * - Titles stay whole: the stylesheet cuts them with an ellipsis.
 */
class LayOutCalendarAction
{
    /**
     * @param  Collection<int, CalendarEntry>  $entries
     * @param  array<string, array<int, string>>  $birthdays  names by local date (Y-m-d)
     * @return array<int, DayData>
     */
    public function execute(CarbonImmutable $today, Collection $entries, array $birthdays = []): array
    {
        $today = $today->startOfDay();
        $firstDay = $today->startOfWeek(CarbonImmutable::MONDAY);

        $bars = [];
        $lines = [];

        for ($row = 0; $row < 6; $row++) {
            [$rowBars, $rowLines] = $this->layOutBars($firstDay->addWeeks($row), $entries->filter->isBar());

            $bars = [...$bars, ...$rowBars];
            $lines = [...$lines, ...$rowLines];
        }

        return collect(range(0, 41))
            ->map(function (int $offset) use ($firstDay, $today, $entries, $bars, $lines, $birthdays) {
                $day = $firstDay->addDays($offset);
                $key = $day->format('Y-m-d');
                $dayBars = $bars[$key] ?? [];

                $dayLines = $entries
                    ->reject->isBar()
                    ->filter(fn (CalendarEntry $entry) => $entry->icon === null && $entry->touches($day))
                    ->merge($lines[$key] ?? []);

                return new DayData(
                    label: $day->day === 1 ? "{$day->day} {$this->month($day)}" : (string) $day->day,
                    past: $day->lessThan($today),
                    today: $day->equalTo($today),
                    weekend: $day->isWeekend(),
                    birthday: isset($birthdays[$key]) ? implode(', ', $birthdays[$key]) : null,
                    broom: $entries->contains(fn (CalendarEntry $entry) => $entry->icon === 'broom' && $entry->touches($day)),
                    bars: $dayBars,
                    events: $this->fit($this->sort($dayLines), 3 - count($dayBars)),
                );
            })
            ->all();
    }

    /**
     * @param  Collection<int, CalendarEntry>  $entries
     * @return array{array<string, array<int, BarSegmentData>>, array<string, array<int, CalendarEntry>>}
     */
    protected function layOutBars(CarbonImmutable $rowStart, Collection $entries): array
    {
        $rowEnd = $rowStart->addDays(6);

        $rowEntries = $entries
            ->filter(fn (CalendarEntry $bar) => $bar->firstDay->lessThanOrEqualTo($rowEnd) && $bar->lastDay->greaterThanOrEqualTo($rowStart))
            ->sortBy([
                fn (CalendarEntry $a, CalendarEntry $b) => $a->firstDay->max($rowStart) <=> $b->firstDay->max($rowStart),
                fn (CalendarEntry $a, CalendarEntry $b) => $b->lastDay <=> $a->lastDay,
                fn (CalendarEntry $a, CalendarEntry $b) => $a->order <=> $b->order,
                fn (CalendarEntry $a, CalendarEntry $b) => $a->title <=> $b->title,
            ]);

        $tracks = [[], []];
        $lines = [];

        foreach ($rowEntries as $bar) {
            $days = collect(range(0, 6))
                ->map(fn (int $offset) => $rowStart->addDays($offset))
                ->filter(fn (CarbonImmutable $day) => $bar->touches($day))
                ->map(fn (CarbonImmutable $day) => $day->format('Y-m-d'))
                ->values();

            $track = collect([0, 1])->first(fn (int $track) => $days->every(fn (string $day) => ! isset($tracks[$track][$day])));

            if ($track === null) {
                $days->each(function (string $day) use (&$lines, $bar) {
                    $lines[$day][] = $bar;
                });

                continue;
            }

            $reachesEnd = $days->last() === $bar->lastDay->format('Y-m-d');

            $days->each(function (string $day, int $index) use (&$tracks, $track, $bar, $days, $reachesEnd) {
                $tracks[$track][$day] = $index === 0
                    ? new BarSegmentData($bar->color, $this->position($bar, $day), $bar->title, $days->count(), $reachesEnd && $days->count() > 1)
                    : new BarSegmentData($bar->color, $this->position($bar, $day), null);
            });
        }

        $segments = collect(range(0, 6))
            ->map(fn (int $offset) => $rowStart->addDays($offset)->format('Y-m-d'))
            ->mapWithKeys(fn (string $day) => [$day => match (true) {
                isset($tracks[1][$day]) => [$tracks[0][$day] ?? new BarSegmentData(null, BarPosition::Middle, null), $tracks[1][$day]],
                isset($tracks[0][$day]) => [$tracks[0][$day]],
                default => [],
            }])
            ->all();

        return [$segments, $lines];
    }

    protected function position(CalendarEntry $bar, string $day): BarPosition
    {
        $starts = $bar->firstDay->format('Y-m-d') === $day;
        $ends = $bar->lastDay->format('Y-m-d') === $day;

        return match (true) {
            $starts && $ends => BarPosition::Single,
            $starts => BarPosition::Start,
            $ends => BarPosition::End,
            default => BarPosition::Middle,
        };
    }

    /**
     * @param  Collection<int, CalendarEntry>  $lines
     * @return Collection<int, CalendarEntry>
     */
    protected function sort(Collection $lines): Collection
    {
        return $lines
            ->sortBy([
                fn (CalendarEntry $a, CalendarEntry $b) => $b->holiday <=> $a->holiday,
                fn (CalendarEntry $a, CalendarEntry $b) => $b->isAllDay() <=> $a->isAllDay(),
                fn (CalendarEntry $a, CalendarEntry $b) => $a->startsAt <=> $b->startsAt,
                fn (CalendarEntry $a, CalendarEntry $b) => $a->order <=> $b->order,
                fn (CalendarEntry $a, CalendarEntry $b) => $a->title <=> $b->title,
            ])
            ->values();
    }

    /**
     * @param  Collection<int, CalendarEntry>  $lines
     * @return array<int, EventData>
     */
    protected function fit(Collection $lines, int $room): array
    {
        $events = $lines->map(fn (CalendarEntry $entry) => new EventData(
            $entry->title,
            $entry->holiday ? null : $entry->color,
            $entry->holiday,
        ));

        if ($events->count() <= $room) {
            return $events->all();
        }

        $shown = $room - 1;

        return [
            ...$events->take($shown)->all(),
            new EventData('+'.($events->count() - $shown), null, false, more: true),
        ];
    }

    protected function month(CarbonImmutable $day): string
    {
        return ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'][$day->month - 1];
    }
}
