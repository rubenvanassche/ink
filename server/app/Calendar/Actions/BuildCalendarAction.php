<?php

namespace App\Calendar\Actions;

use App\Calendar\Birthday;
use App\Calendar\CalendarEntry;
use App\Calendar\CalendarSource;
use App\Calendar\CalendarWeeks;
use App\Frame\Data\LegendItemData;
use App\Models\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Spatie\Holidays\Holiday;
use Spatie\Holidays\Holidays;

/*
 * The calendar part of a frame for a moment: the stored events of the calendars in
 * config.yaml with the event rules applied, deduplicated and joined, Belgian public holidays
 * and the birthdays (of config.yaml and the contacts), laid out over the six weeks from the
 * Monday of that moment's week.
 */
class BuildCalendarAction
{
    public function __construct(
        protected ApplyEventRulesAction $applyEventRules,
        protected CombineCalendarEntriesAction $combineCalendarEntries,
        protected LayOutCalendarAction $layOutCalendar,
        protected GatherBirthdaysAction $gatherBirthdays,
    ) {}

    public function execute(CarbonImmutable $moment): CalendarWeeks
    {
        $timezone = config('frame.schedule.timezone');

        $today = $moment->setTimezone($timezone)->startOfDay();
        $from = $today->startOfWeek(CarbonImmutable::MONDAY);
        $until = $from->addWeeks(6);

        $sources = CalendarSource::all();

        $events = $this->applyEventRules
            ->execute($this->events($sources, $from, $until, $timezone))
            ->map(fn (CalendarEntry $entry) => $entry->with(title: $this->withoutEmoji($entry->title)));

        $entries = $this->combineCalendarEntries
            ->execute($events)
            ->merge($this->holidays($from, $until, $timezone));

        return new CalendarWeeks(
            $from,
            $until,
            $this->layOutCalendar->execute($today, $entries, $this->birthdays($from, $until)),
            $sources->map(fn (CalendarSource $source) => new LegendItemData($source->label, $source->color))->all(),
        );
    }

    /**
     * @param  Collection<int, CalendarSource>  $sources
     * @return Collection<int, CalendarEntry>
     */
    protected function events(Collection $sources, CarbonImmutable $from, CarbonImmutable $until, string $timezone): Collection
    {
        if ($sources->isEmpty()) {
            return collect();
        }

        $sourceOf = $sources
            ->flatMap(fn (CalendarSource $source) => collect($source->entities)->mapWithKeys(fn (string $entity) => [$entity => $source]))
            ->all();

        return CalendarEvent::query()
            ->with('calendar')
            ->whereHas('calendar', fn ($query) => $query->whereIn('entity_id', array_keys($sourceOf)))
            ->overlapping($from, $until)
            ->get()
            ->toBase()
            ->map(function (CalendarEvent $event) use ($sourceOf, $timezone) {
                $source = $sourceOf[$event->calendar->entity_id];

                return new CalendarEntry(
                    $event->title,
                    $event->firstDay($timezone),
                    $event->lastDay($timezone),
                    $event->all_day ? null : $event->starts_at->setTimezone($timezone),
                    $source->color,
                    order: $source->position,
                    calendar: $event->calendar->entity_id,
                );
            })
            ->values();
    }

    /*
     * The frame fonts have no emoji, and Chrome would draw an empty box for one. A title that is
     * only emoji keeps them, so the event does not turn into an empty line.
     */
    protected function withoutEmoji(string $title): string
    {
        $stripped = trim(preg_replace('/\s*[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]+/u', '', $title));

        return $stripped === '' ? $title : $stripped;
    }

    /** @return Collection<int, CalendarEntry> */
    protected function holidays(CarbonImmutable $from, CarbonImmutable $until, string $timezone): Collection
    {
        return collect(range($from->year, $until->subDay()->year))
            ->flatMap(fn (int $year) => Holidays::for(country: 'be', year: $year)->get())
            ->map(function (Holiday $holiday) use ($timezone) {
                $day = CarbonImmutable::parse($holiday->date->format('Y-m-d'), $timezone);

                return new CalendarEntry($this->holidayName($holiday->name), $day, $day, holiday: true);
            })
            ->filter(fn (CalendarEntry $holiday) => $holiday->firstDay->greaterThanOrEqualTo($from) && $holiday->firstDay->lessThan($until))
            ->values();
    }

    /*
     * The names of spatie/holidays, shortened as in the design so they fit a day cell.
     */
    protected function holidayName(string $name): string
    {
        return match ($name) {
            'Dag van de Arbeid' => 'Dag vd Arbeid',
            'Nationale Feestdag' => 'Nat. feestdag',
            'OLH Hemelvaart' => 'Hemelvaart',
            default => $name,
        };
    }

    /** @return array<string, array<int, string>> */
    protected function birthdays(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $birthdays = $this->gatherBirthdays->execute();

        return collect(range(0, (int) round($from->diffInDays($until)) - 1))
            ->map(fn (int $offset) => $from->addDays($offset))
            ->mapWithKeys(fn (CarbonImmutable $day) => [
                $day->format('Y-m-d') => $birthdays
                    ->filter(fn (Birthday $birthday) => $birthday->fallsOn($day))
                    ->pluck('name')
                    ->all(),
            ])
            ->filter()
            ->all();
    }
}
