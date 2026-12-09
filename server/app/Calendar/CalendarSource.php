<?php

namespace App\Calendar;

use App\Frame\Data\Enums\CalendarColor;
use Illuminate\Support\Collection;

/*
 * One item under `calendars:` in config.yaml: one legend entry with its label and ink, fed by
 * one or more Home Assistant calendar entities. `position` is its place in the list, which is
 * the order of the legend and decides ties.
 */
class CalendarSource
{
    /** @param array<int, string> $entities */
    public function __construct(
        public array $entities,
        public string $label,
        public CalendarColor $color,
        public int $position,
    ) {}

    /** @return Collection<int, self> */
    public static function all(): Collection
    {
        return collect(config('frame.calendars'))
            ->values()
            ->map(fn (array $calendar, int $position) => new self(
                array_values((array) $calendar['entity']),
                $calendar['label'],
                CalendarColor::fromInkName($calendar['colour']),
                $position,
            ));
    }

    /** @return array<int, string> every entity of every calendar, in the order of config.yaml */
    public static function entities(): array
    {
        return self::all()->flatMap(fn (self $source) => $source->entities)->values()->all();
    }

    public static function forEntity(string $entityId): ?self
    {
        return self::all()->first(fn (self $source) => in_array($entityId, $source->entities, true));
    }

    /**
     * The calendar a rule names: an entity id (it starts with `calendar.`) or the label of a
     * legend entry, which stands for all of its entities.
     *
     * @return ?array<int, string> the entity ids, or null when no calendar has that name
     */
    public static function entitiesNamed(string $name): ?array
    {
        if (str_starts_with($name, 'calendar.')) {
            return self::forEntity($name) === null ? null : [$name];
        }

        return self::all()->first(fn (self $source) => $source->label === $name)?->entities;
    }
}
