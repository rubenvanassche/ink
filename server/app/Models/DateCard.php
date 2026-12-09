<?php

namespace App\Models;

use App\Frame\Data\DateCardData;
use App\Frame\DateCards\Decoration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/* The card a day got at its first device render, kept for the rest of that day. */
class DateCard extends Model
{
    protected $guarded = [];

    public static function forDay(CarbonImmutable $day): ?self
    {
        return self::query()->where('date', $day->format('Y-m-d'))->first();
    }

    /* Null when the stored card no longer exists, so the caller chooses again. */
    public function card(): ?DateCardData
    {
        $decoration = Decoration::tryFrom($this->decoration ?? '');

        if ($this->decoration !== null && $decoration === null) {
            return null;
        }

        return DateCardData::forDay(CarbonImmutable::parse($this->date, config('frame.schedule.timezone')), $decoration);
    }
}
