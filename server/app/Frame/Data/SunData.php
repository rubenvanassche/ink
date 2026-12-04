<?php

namespace App\Frame\Data;

use Illuminate\Support\Carbon;
use Spatie\LaravelData\Data;

class SunData extends Data
{
    /*
     * Sunrise, sunset and the moment of the frame, as hours and minutes on the same day.
     */
    public function __construct(
        public string $rise,
        public string $set,
        public string $now,
    ) {}

    /*
     * The share of the day between sunrise and sunset that has passed: 0 at sunrise, 1 at
     * sunset, null while the sun is down.
     */
    public function progress(): ?float
    {
        $rise = $this->minutes($this->rise);
        $set = $this->minutes($this->set);
        $now = $this->minutes($this->now);

        if ($now < $rise) {
            return null;
        }

        if ($now > $set) {
            return null;
        }

        return ($now - $rise) / ($set - $rise);
    }

    protected function minutes(string $time): int
    {
        $moment = Carbon::createFromFormat('H:i', $time);

        return $moment->hour * 60 + $moment->minute;
    }
}
