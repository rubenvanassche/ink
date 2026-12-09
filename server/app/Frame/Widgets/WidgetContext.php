<?php

namespace App\Frame\Widgets;

use App\Astronomy\Sun;
use App\Astronomy\SunTimes;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Weather\WeatherReport;
use Carbon\CarbonImmutable;

/*
 * What a widget provider gets: the local moment of the frame, the weather (null when there is
 * none, or when it is too old), the battery voltage the device reported last (null outside
 * device frames), the shopping list and the garbage collections (null when there are none,
 * they are too old, or outside device frames).
 */
class WidgetContext
{
    public function __construct(
        public CarbonImmutable $moment,
        public ?WeatherReport $weather = null,
        public ?int $batteryMv = null,
        public ?GroceryList $groceries = null,
        public ?GarbageSchedule $garbage = null,
    ) {
        $this->moment = $moment->setTimezone(config('frame.schedule.timezone'));
    }

    public function sunTimes(?CarbonImmutable $day = null): SunTimes
    {
        return app(Sun::class)->times($day ?? $this->moment);
    }

    public function isDaytime(): bool
    {
        return $this->sunTimes()->isUp($this->moment);
    }
}
