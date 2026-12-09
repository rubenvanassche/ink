<?php

namespace App\Weather;

use Carbon\CarbonImmutable;

/*
 * A source that answers with a fixed report, or fails. For tests and the band preview.
 */
class FakeWeatherSource implements WeatherSource
{
    public int $calls = 0;

    public function __construct(
        protected ?WeatherReport $report = null,
        protected ?string $failure = null,
    ) {}

    public function report(CarbonImmutable $moment): WeatherReport
    {
        $this->calls++;

        if ($this->failure !== null) {
            throw new WeatherSourceException($this->failure);
        }

        return $this->report ?? new WeatherReport($moment);
    }
}
