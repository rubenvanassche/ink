<?php

namespace App\Models;

use App\Calendar\CalendarSource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/*
 * A Home Assistant calendar entity and the state of its last refresh. The events of the last
 * successful refresh stay, also while later refreshes fail.
 */
class Calendar extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'refreshed_at' => 'immutable_datetime',
            'refreshed_from' => 'immutable_datetime',
            'refreshed_until' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }

    /**
     * Every entity of the calendars of config.yaml in their order, with its number of stored
     * events. An entity that was never refreshed is a new, unsaved model.
     *
     * @return Collection<int, Calendar>
     */
    public static function ofConfig(): Collection
    {
        $stored = self::query()->withCount('events')->whereIn('entity_id', CalendarSource::entities())->get()->keyBy('entity_id');

        return new Collection(collect(CalendarSource::entities())
            ->map(fn (string $entity) => $stored->get($entity) ?? new self(['entity_id' => $entity, 'events_count' => 0]))
            ->all());
    }

    /** @return HasMany<CalendarEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }

    public function source(): CalendarSource
    {
        return CalendarSource::forEntity($this->entity_id);
    }

    public function isFailing(): bool
    {
        if ($this->failed_at === null) {
            return false;
        }

        return $this->refreshed_at === null || $this->failed_at->greaterThan($this->refreshed_at);
    }
}
