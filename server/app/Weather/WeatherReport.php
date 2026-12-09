<?php

namespace App\Weather;

use App\Frame\Data\DayWeatherData;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/*
 * Everything the widgets and the date card know about the weather, in our own terms. A source
 * (Home Assistant, a fake) fills it; nothing else reads a source's field names. A part the
 * source does not have is null: `rain`, `warnings`, `pollen` or `airQualityIndex` unknown is
 * not the same as no rain, no warnings, no pollen or clean air.
 */
class WeatherReport extends Data
{
    /**
     * @param  array<int, DayForecast>  $days  local days, today first when the source still has it
     * @param  array<int, HourForecast>  $hours
     * @param  ?array<int, WeatherWarning>  $warnings
     * @param  ?array<int, PollenReading>  $pollen
     * @param  array<int, string>  $problems  parts the source could not give, for the preview index
     */
    public function __construct(
        public CarbonImmutable $fetchedAt,
        public ?CurrentWeather $current = null,
        public array $days = [],
        public array $hours = [],
        public ?RainForecast $rain = null,
        public ?array $warnings = null,
        public ?array $pollen = null,
        public ?int $airQualityIndex = null,
        public array $problems = [],
    ) {}

    public function day(CarbonImmutable $date): ?DayForecast
    {
        $date = $date->setTimezone(config('frame.schedule.timezone'))->format('Y-m-d');

        return collect($this->days)->first(fn (DayForecast $day) => $day->date === $date);
    }

    /**
     * The hours that start from the hour of `$from` up to (not including) `$until`.
     *
     * @return array<int, HourForecast>
     */
    public function hoursBetween(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $from = $from->startOfHour();

        return collect($this->hours)
            ->filter(fn (HourForecast $hour) => $hour->time->greaterThanOrEqualTo($from) && $hour->time->lessThan($until))
            ->values()
            ->all();
    }

    /*
     * The forecast of a local day as the date card rules read it.
     */
    public function dayWeather(CarbonImmutable $date): ?DayWeatherData
    {
        return $this->day($date)?->dayWeather();
    }
}
