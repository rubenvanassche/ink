<?php

namespace App\Weather\Actions;

use App\Weather\WeatherReport;
use App\Weather\WeatherSource;
use App\Weather\WeatherSourceException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/*
 * The weather for a device frame. A refresh asks the source, at most once per five minutes so
 * a few button presses in a row ask Home Assistant once, and keeps the answer. When the source
 * fails, the last good answer stays in use while it is younger than `weather.max_age_minutes`
 * (3 hours); after that the frame has no weather: Weer shows empty values and the other
 * weather widgets disappear (docs/ARCHITECTURE.md section 7).
 */
class GatherWeatherAction
{
    public function __construct(protected WeatherSource $source) {}

    public function execute(CarbonImmutable $moment, bool $refresh = false): ?WeatherReport
    {
        if ($refresh) {
            $this->refresh();
        }

        $report = $this->stored();

        if ($report === null) {
            return null;
        }

        if ($report->fetchedAt->addMinutes(config('frame.weather.max_age_minutes'))->lessThan($moment)) {
            return null;
        }

        return $report;
    }

    public function stored(): ?WeatherReport
    {
        $stored = Cache::get('weather:report');

        return $stored === null ? null : WeatherReport::from(json_decode($stored, true));
    }

    /** @return ?array{message: string, at: string} */
    public function lastError(): ?array
    {
        return Cache::get('weather:error');
    }

    protected function refresh(): void
    {
        $stored = $this->stored();

        if ($stored !== null && $stored->fetchedAt->between(now()->subMinutes(5), now())) {
            return;
        }

        try {
            $report = $this->source->report(CarbonImmutable::now());
        } catch (WeatherSourceException $exception) {
            Cache::forever('weather:error', ['message' => $exception->getMessage(), 'at' => now()->toIso8601String()]);

            return;
        }

        Cache::forever('weather:report', $report->toJson());
        Cache::forget('weather:error');
    }
}
