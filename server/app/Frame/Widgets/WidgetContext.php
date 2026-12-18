<?php

namespace App\Frame\Widgets;

use App\Astronomy\Sun;
use App\Astronomy\SunTimes;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Weather\WeatherReport;
use Carbon\CarbonImmutable;

/*
 * What a widget provider gets: the moment of the frame in local time, and the weather, the last
 * battery voltage, the shopping list and the garbage collections of a device frame (null when
 * the frame has none).
 */
class WidgetContext
{
    public function __construct(
        public CarbonImmutable $moment,
        public ?WeatherReport $weather = null,
        public ?int $batteryMv = null,
        public ?GroceryList $groceries = null,
        public ?GarbageSchedule $garbage = null,
    ) {}

    public function sunTimes(?CarbonImmutable $day = null): SunTimes
    {
        return app(Sun::class)->times($day ?? $this->moment);
    }

    public function isDaytime(): bool
    {
        return $this->sunTimes()->isUp($this->moment);
    }
}
