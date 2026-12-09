<?php

namespace App\Frame\Widgets;

use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Weather\WeatherReport;
use Carbon\CarbonImmutable;

class BandSituation
{
    /**
     * @param  array<int, WidgetKind>  $previous  the widgets of the previous frame
     * @param  array<int, array{name: string, date: string}>  $birthdays  in place of the birthdays of config.yaml
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $description,
        public CarbonImmutable $moment,
        public WeatherReport $weather,
        public array $previous = [],
        public ?int $batteryMv = null,
        public array $birthdays = [],
        public ?GroceryList $groceries = null,
        public ?GarbageSchedule $garbage = null,
    ) {}

    public function context(): WidgetContext
    {
        return new WidgetContext($this->moment, $this->weather, $this->batteryMv, $this->groceries, $this->garbage);
    }
}
