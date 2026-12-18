<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
 * An all day event has dates without a time zone: `starts_on` is its first day, `ends_on` the
 * day after its last day, as Home Assistant gives them. A timed event has two moments in UTC,
 * `starts_at` and `ends_at`.
 */
class CalendarEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'all_day' => 'boolean',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Calendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(Calendar::class);
    }

    /*
     * The events that touch the local days from `$from` up to `$until`, both local midnights.
     */
    #[Scope]
    protected function overlapping(Builder $query, CarbonImmutable $from, CarbonImmutable $until): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $allDay) => $allDay
                ->where('all_day', true)
                ->whereDate('starts_on', '<', $until->format('Y-m-d'))
                ->whereDate('ends_on', '>', $from->format('Y-m-d')))
            ->orWhere(fn (Builder $timed) => $timed
                ->where('all_day', false)
                ->where('starts_at', '<', $until->utc())
                ->where('ends_at', '>', $from->utc())));
    }

    public function firstDay(string $timezone): CarbonImmutable
    {
        if ($this->all_day) {
            return CarbonImmutable::parse($this->starts_on->format('Y-m-d'), $timezone);
        }

        return $this->starts_at->setTimezone($timezone)->startOfDay();
    }

    /*
     * The last local day the event touches. A timed event that ends at midnight does not touch
     * the next day.
     */
    public function lastDay(string $timezone): CarbonImmutable
    {
        if ($this->all_day) {
            return CarbonImmutable::parse($this->ends_on->format('Y-m-d'), $timezone)->subDay();
        }

        if ($this->ends_at->lessThanOrEqualTo($this->starts_at)) {
            return $this->firstDay($timezone);
        }

        return $this->ends_at->subSecond()->setTimezone($timezone)->startOfDay();
    }
}
