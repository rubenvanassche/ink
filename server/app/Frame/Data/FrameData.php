<?php

namespace App\Frame\Data;

use App\DataDisk\DataDisk;
use App\Garbage\GarbageSchedule;
use App\Groceries\GroceryList;
use App\Weather\WeatherReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Spatie\LaravelData\Data;

class FrameData extends Data
{
    /**
     * @param  array<int, WidgetData>  $widgets
     * @param  array<int, DayData>  $days
     * @param  array<int, LegendItemData>  $legend
     * @param  array<int, WidgetCandidateData>  $candidates  every widget that wanted a column, ranked (live frames only)
     * @param  ?WeatherReport  $weatherReport  the weather the widgets and the date card read (live frames only)
     * @param  ?GroceryList  $groceryList  the shopping list Boodschappen read (live frames only)
     * @param  ?GarbageSchedule  $garbageSchedule  the collections Afval read (live frames only)
     */
    public function __construct(
        public string $slug,
        public string $photo,
        public string $photoAlt,
        public CarbonImmutable $updatedAt,
        public DateCardData $dateCard,
        public array $widgets,
        public array $days,
        public array $legend,
        public array $candidates = [],
        public ?WeatherReport $weatherReport = null,
        public ?GroceryList $groceryList = null,
        public ?GarbageSchedule $garbageSchedule = null,
    ) {}

    /*
     * `photo` is a path in the sample photos (`server/resources/scenarios/photos/`), or
     * `album/` and a path in the photos folder of the data disk for a synced album photo.
     */
    public function photoPath(): string
    {
        if (str_starts_with($this->photo, 'album/')) {
            return DataDisk::fromConfig()->photosPath().'/'.Str::after($this->photo, 'album/');
        }

        return resource_path("scenarios/photos/{$this->photo}");
    }

    public function photoUrl(): string
    {
        if (str_starts_with($this->photo, 'album/')) {
            return route('albumPhotos.show', ['path' => Str::after($this->photo, 'album/')]);
        }

        return route('scenarioPhotos.show', ['path' => $this->photo]);
    }

    public function updatedLabel(): string
    {
        $weekday = ['ma', 'di', 'wo', 'do', 'vr', 'za', 'zo'][$this->updatedAt->dayOfWeekIso - 1];

        $month = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'][$this->updatedAt->month - 1];

        return "Bijgewerkt {$weekday} {$this->updatedAt->day} {$month} · {$this->updatedAt->hour}u";
    }
}
