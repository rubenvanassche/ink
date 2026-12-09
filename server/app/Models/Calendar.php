<?php

namespace App\Models;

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

    /** @return HasMany<CalendarEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }
}
