<?php

namespace App\Models;

use App\Frame\Data\DateCardData;
use App\Frame\Data\DayWeatherData;
use App\Frame\DateCards\Decoration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/* The card a day got at its first device render, kept for the rest of that day. */
class DateCard extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'decoration' => Decoration::class,
            'weather' => DayWeatherData::class,
        ];
    }

    public static function forDay(CarbonImmutable $day): ?self
    {
        return self::query()->where('date', $day->format('Y-m-d'))->first();
    }

    public function card(): DateCardData
    {
        return DateCardData::forDay(CarbonImmutable::parse($this->date, config('frame.schedule.timezone')), $this->decoration);
    }
}
