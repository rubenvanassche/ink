<?php

namespace App\HomeAssistant;

use App\Frame\Data\Enums\PollenLevel;
use App\Frame\Icons\WeatherCondition;
use App\Weather\CurrentWeather;
use App\Weather\DayForecast;
use App\Weather\Enums\WarningLevel;
use App\Weather\HourForecast;
use App\Weather\PollenReading;
use App\Weather\RainForecast;
use App\Weather\RainStep;
use App\Weather\WeatherReport;
use App\Weather\WeatherWarning;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
 * The weather from Home Assistant: the KMI weather entity, its radar, warnings and pollen
 * sensors, the hourly UV index of a Met.no weather entity and the air quality and gust sensors
 * of OpenWeatherMap, all in metric units (docs/ARCHITECTURE.md section 7). The weather entity
 * must answer; another part that fails stays unknown and is logged.
 */
class HomeAssistantWeather
{
    public function stored(): StoredAnswer
    {
        return new StoredAnswer('home-assistant:weather:'.config('frame.weather.entity'), WeatherReport::class, pauseMinutes: 5, keepMinutes: 180);
    }

    public function fresh(): ?WeatherReport
    {
        return $this->stored()->fresh(fn () => $this->report(CarbonImmutable::now()));
    }

    public function report(CarbonImmutable $moment): WeatherReport
    {
        $entity = config('frame.weather.entity');

        if (blank($entity)) {
            throw new HomeAssistantException('weather.entity is not set in config.yaml, so the frame has no weather.');
        }

        $state = $this->state($entity);
        $uvByHour = $this->optional('uv_entity', fn (string $uvEntity) => $this->uvByHour($uvEntity)) ?? [];

        return new WeatherReport(
            fetchedAt: $moment,
            current: new CurrentWeather(
                temperature: $state['attributes']['temperature'] ?? null,
                condition: WeatherCondition::fromHomeAssistant($state['state']),
                windSpeed: $state['attributes']['wind_speed'] ?? null,
                windGust: $this->optional('gust_entity', fn (string $gustEntity) => $this->number($this->state($gustEntity)['state'])) ?? $state['attributes']['wind_gust_speed'] ?? null,
                windBearing: $state['attributes']['wind_bearing'] ?? null,
                uvIndex: $uvByHour['now'] ?? $state['attributes']['uv_index'] ?? null,
            ),
            days: array_map(fn (array $item) => $this->day($item), $this->forecast($entity, 'daily')),
            hours: array_map(fn (array $item) => $this->hour($item, $uvByHour), $this->forecast($entity, 'hourly')),
            rain: $this->optional('rain_entity', fn (string $rainEntity) => $this->rain($rainEntity)),
            warnings: $this->optional('warning_entity', fn (string $warningEntity) => $this->warnings($warningEntity)),
            pollen: $this->pollen(),
            airQualityIndex: $this->optional('air_quality_entity', fn (string $airEntity) => $this->airQualityIndex($airEntity)),
        );
    }

    /*
     * A part of the report from the entity of `weather.<key>`: null when the key is not set or
     * the entity fails.
     */
    protected function optional(string $key, Closure $read): mixed
    {
        $entity = config("frame.weather.{$key}");

        if (blank($entity)) {
            return null;
        }

        try {
            return $read($entity);
        } catch (HttpClientException $exception) {
            Log::warning("Weather {$key} {$entity}: {$exception->getMessage()}");

            return null;
        }
    }

    /** @return array<string, mixed> */
    protected function state(string $entity): array
    {
        return Http::homeAssistant()->get("/api/states/{$entity}")->json();
    }

    /** @return array<int, array<string, mixed>> */
    protected function forecast(string $entity, string $type): array
    {
        return $this->service('weather', 'get_forecasts', ['entity_id' => $entity, 'type' => $type])[$entity]['forecast'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function service(string $domain, string $service, array $data): array
    {
        return Http::homeAssistant()->post("/api/services/{$domain}/{$service}?return_response", $data)->json('service_response') ?? [];
    }

    /** @param array<string, mixed> $item */
    protected function day(array $item): DayForecast
    {
        return new DayForecast(
            date: $this->localMoment($item['datetime'])->format('Y-m-d'),
            condition: WeatherCondition::fromHomeAssistant($item['condition']),
            maxTemperature: $item['temperature'] ?? null,
            minTemperature: $item['templow'] ?? null,
            precipitation: $item['precipitation'] ?? null,
            windSpeed: $item['wind_speed'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int|string, float>  $uvByHour
     */
    protected function hour(array $item, array $uvByHour): HourForecast
    {
        $time = $this->localMoment($item['datetime']);

        return new HourForecast(
            time: $time,
            condition: WeatherCondition::fromHomeAssistant($item['condition']),
            temperature: $item['temperature'] ?? null,
            precipitation: $item['precipitation'] ?? null,
            windSpeed: $item['wind_speed'] ?? null,
            windGust: $item['wind_gust_speed'] ?? null,
            windBearing: $item['wind_bearing'] ?? null,
            uvIndex: $item['uv_index'] ?? $uvByHour[$time->getTimestamp()] ?? null,
        );
    }

    /**
     * The UV index now and per hour, by the timestamp of the hour, from the hourly forecast of
     * a weather entity (KMI has none).
     *
     * @return array<int|string, float>
     */
    protected function uvByHour(string $entity): array
    {
        return collect($this->forecast($entity, 'hourly'))
            ->filter(fn (array $item) => isset($item['uv_index']))
            ->mapWithKeys(fn (array $item) => [$this->localMoment($item['datetime'])->getTimestamp() => (float) $item['uv_index']])
            ->put('now', $this->state($entity)['attributes']['uv_index'] ?? null)
            ->all();
    }

    /*
     * OpenWeatherMap's index from 1 (good) to 5 (very poor) becomes the middle of the band of
     * the European Air Quality Index with the same word.
     */
    protected function airQualityIndex(string $entity): ?int
    {
        return match ($this->state($entity)['state']) {
            '1' => 10,
            '2' => 30,
            '3' => 50,
            '4' => 70,
            '5' => 90,
            default => null,
        };
    }

    protected function rain(string $entity): ?RainForecast
    {
        $steps = collect($this->service('irm_kmi', 'get_forecasts_radar', ['entity_id' => $entity])[$entity]['forecast'] ?? [])
            ->map(fn (array $item) => new RainStep($this->localMoment($item['datetime']), (float) $item['precipitation']))
            ->sortBy(fn (RainStep $step) => $step->time->getTimestamp())
            ->values();

        if ($steps->count() < 2) {
            return null;
        }

        return new RainForecast((int) $steps[0]->time->diffInMinutes($steps[1]->time), $steps->all());
    }

    /** @return array<int, WeatherWarning> */
    protected function warnings(string $entity): array
    {
        return collect($this->state($entity)['attributes']['warnings'] ?? [])
            ->filter(fn (array $warning) => WarningLevel::tryFrom((int) $warning['level']) !== null)
            ->map(fn (array $warning) => new WeatherWarning(
                level: WarningLevel::from((int) $warning['level']),
                type: $this->warningType($warning['slug']),
                from: $this->localMoment($warning['starts_at']),
                until: isset($warning['ends_at']) ? $this->localMoment($warning['ends_at']) : null,
            ))
            ->values()
            ->all();
    }

    protected function warningType(string $slug): string
    {
        return match ($slug) {
            'wind' => 'wind',
            'rain' => 'regen',
            'ice_or_snow' => 'sneeuw of ijzel',
            'thunder', 'thunder_wind_rain', 'thunderstorm_strong_gusts', 'thunderstorm_large_rainfall' => 'onweer',
            'fog' => 'mist',
            'cold', 'coldspell' => 'koude',
            'heat' => 'hitte',
            'storm_surge' => 'stormtij',
            default => 'weer',
        };
    }

    /*
     * The level of each plant of `weather.pollen`, from the colour of the KMI scale. Null when
     * no sensor answered.
     *
     * @return ?array<int, PollenReading>
     */
    protected function pollen(): ?array
    {
        $readings = collect(config('frame.weather.pollen'))
            ->map(function (array $sensor) {
                try {
                    $state = $this->state($sensor['entity'])['state'];
                } catch (HttpClientException $exception) {
                    Log::warning("Weather pollen {$sensor['entity']}: {$exception->getMessage()}");

                    return null;
                }

                return new PollenReading($sensor['plant'], match ($state) {
                    'yellow' => PollenLevel::Low,
                    'orange' => PollenLevel::Moderate,
                    'red' => PollenLevel::High,
                    'purple' => PollenLevel::VeryHigh,
                    default => null,
                });
            })
            ->filter()
            ->values();

        return $readings->isEmpty() ? null : $readings->all();
    }

    protected function localMoment(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, config('frame.schedule.timezone'))->setTimezone(config('frame.schedule.timezone'));
    }

    protected function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
