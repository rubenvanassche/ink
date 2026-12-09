<?php

namespace App\Weather;

use Carbon\CarbonImmutable;

/*
 * Where the weather comes from. GatherWeatherAction asks it before a device render and keeps
 * the last good answer.
 */
interface WeatherSource
{
    /** @throws WeatherSourceException */
    public function report(CarbonImmutable $moment): WeatherReport;
}
